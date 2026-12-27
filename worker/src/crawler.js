import { createHash } from "node:crypto";
import { lookup } from "node:dns/promises";
import { isIP } from "node:net";
import { access, mkdir, rm, writeFile } from "node:fs/promises";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import robotsParser from "robots-parser";

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), "../..");
const userAgent = "QA-Assistant/0.1";
const navigationTimeoutMs = 30_000;
const linkTimeoutMs = 15_000;

function sleep(milliseconds) {
    return new Promise((resolvePromise) =>
        setTimeout(resolvePromise, milliseconds),
    );
}

function redactSecrets(value, secrets = []) {
    let sanitized = String(value);
    for (const secret of secrets) {
        if (secret) {
            sanitized = sanitized.replaceAll(secret, "[redacted]");
            sanitized = sanitized.replaceAll(
                encodeURIComponent(secret),
                "[redacted]",
            );
        }
    }
    return sanitized;
}

function sanitizeUrl(value, secrets = []) {
    try {
        const url = new URL(value);
        url.username = "";
        url.password = "";

        for (const key of url.searchParams.keys()) {
            if (
                /password|token|secret|authorization|auth|session|cookie|api[_-]?key|^code$|^state$|^continue$|^nonce$|^client_secret$/i.test(
                    key,
                )
            ) {
                url.searchParams.set(key, "[redacted]");
            }
        }

        return redactSecrets(url.toString(), secrets);
    } catch {
        return redactSecrets(String(value).slice(0, 2048), secrets);
    }
}

function sanitizeMessage(message, secrets = []) {
    return String(message)
        .replace(/https?:\/\/[^\s"'<>]+/gi, (url) => sanitizeUrl(url))
        .slice(0, 4000)
        .replace(/.*/s, (value) => redactSecrets(value, secrets));
}

function isPrivateIpv4(address) {
    const parts = address.split(".").map(Number);
    const [first, second] = parts;

    return (
        first === 0 ||
        first === 10 ||
        first === 127 ||
        first >= 224 ||
        (first === 169 && second === 254) ||
        (first === 172 && second >= 16 && second <= 31) ||
        (first === 192 && second === 168) ||
        (first === 100 && second >= 64 && second <= 127) ||
        (first === 198 && (second === 18 || second === 19))
    );
}

function isPrivateIpv6(address) {
    const normalized = address.toLowerCase().split("%")[0];

    if (
        normalized === "::" ||
        normalized === "::1" ||
        normalized.startsWith("fc") ||
        normalized.startsWith("fd") ||
        normalized.startsWith("fe8") ||
        normalized.startsWith("fe9") ||
        normalized.startsWith("fea") ||
        normalized.startsWith("feb")
    ) {
        return true;
    }

    const mappedIpv4 = normalized.match(/::ffff:(\d+\.\d+\.\d+\.\d+)$/)?.[1];

    return mappedIpv4 ? isPrivateIpv4(mappedIpv4) : false;
}

async function isPublicExternalUrl(value) {
    const url = new URL(value);
    const hostname = url.hostname.toLowerCase();

    if (
        hostname === "localhost" ||
        hostname.endsWith(".localhost") ||
        hostname.endsWith(".local")
    ) {
        return false;
    }

    const addressType = isIP(hostname);
    if (addressType === 4) {
        return !isPrivateIpv4(hostname);
    }
    if (addressType === 6) {
        return !isPrivateIpv6(hostname);
    }

    const addresses = await lookup(hostname, { all: true, verbatim: true });
    return (
        addresses.length > 0 &&
        addresses.every(({ address }) => {
            const type = isIP(address);
            return type === 4
                ? !isPrivateIpv4(address)
                : type === 6 && !isPrivateIpv6(address);
        })
    );
}

function normalizedHttpUrl(value) {
    try {
        const url = new URL(value);
        if (!["http:", "https:"].includes(url.protocol)) {
            return null;
        }
        url.hash = "";
        return url.toString();
    } catch {
        return null;
    }
}

async function readRobots(context, baseUrl, delayRequest) {
    const robotsUrl = new URL("/robots.txt", baseUrl).toString();
    let body = "";

    try {
        await delayRequest();
        const response = await context.request.get(robotsUrl, {
            timeout: 10_000,
            maxRedirects: 3,
        });
        if (response.status() < 500) {
            body = await response.text();
        }
    } catch {
        // Jika robots.txt tidak dapat dibaca, crawler tetap berjalan sesuai perilaku umum untuk kegagalan 4xx.
    }

    return robotsParser(robotsUrl, body);
}

async function redirectChain(response, secrets = []) {
    const chain = [];
    let request = response?.request();

    while (request) {
        const requestResponse = await request.response().catch(() => null);
        if (requestResponse) {
            chain.unshift({
                url: sanitizeUrl(request.url(), secrets),
                status: requestResponse.status(),
            });
        }
        request = request.redirectedFrom();
    }

    return chain.length > 1 ? chain : [];
}

async function inspectLink(
    context,
    target,
    baseOrigin,
    delayRequest,
    secrets = [],
) {
    try {
        let currentUrl = target;

        for (let redirectCount = 0; redirectCount <= 5; redirectCount += 1) {
            const current = new URL(currentUrl);
            if (
                current.origin !== baseOrigin &&
                !(await isPublicExternalUrl(currentUrl))
            ) {
                return null;
            }

            await delayRequest();
            let response = await context.request.head(currentUrl, {
                timeout: linkTimeoutMs,
                maxRedirects: 0,
            });

            if ([405, 501].includes(response.status())) {
                await response.dispose();
                await delayRequest();
                response = await context.request.get(currentUrl, {
                    timeout: linkTimeoutMs,
                    maxRedirects: 0,
                });
            }

            const status = response.status();
            const location = response.headers().location;
            await response.dispose();

            if ([301, 302, 303, 307, 308].includes(status) && location) {
                if (redirectCount === 5) {
                    return { status: null, redirectLoop: true };
                }
                currentUrl = new URL(location, currentUrl).toString();
                continue;
            }

            return status >= 400 ? { status } : null;
        }

        return { status: null, redirectLoop: true };
    } catch {
        return { status: null };
    }
}

function isLoginPage(pageUrl, loginUrl) {
    try {
        const page = new URL(pageUrl);
        const login = new URL(loginUrl);
        const pagePath = page.pathname.replace(/\/$/, "") || "/";
        const loginPath = login.pathname.replace(/\/$/, "") || "/";

        return page.origin === login.origin && pagePath === loginPath;
    } catch {
        return false;
    }
}

async function findVisibleLocator(page, selectors, label) {
    for (const [index, selector] of [...new Set(selectors.filter(Boolean))].entries()) {
        try {
            const locator = page.locator(selector).first();
            await locator.waitFor({
                state: "visible",
                timeout: index === 0 ? 1200 : 2500,
            });
            return locator;
        } catch {
            // Selector project dapat berubah; lanjutkan ke selector Google yang umum.
        }
    }

    throw new Error(`Elemen ${label} tidak ditemukan. Periksa selector konfigurasi login Google.`);
}

async function persistStorageState(context, storageStatePath) {
    await mkdir(dirname(storageStatePath), { recursive: true, mode: 0o700 });
    await writeFile(
        storageStatePath,
        JSON.stringify(await context.storageState()),
        {
            mode: 0o600,
        },
    );
}

async function loginAndContinue(
    page,
    context,
    loginConfig,
    targetUrl,
    delayRequest,
    storageStatePath,
) {
    const googleLogin = loginConfig.method === "google";
    const requiredFields = googleLogin
        ? [
              "url",
              "google_button_selector",
              "google_identifier_selector",
              "google_identifier_next_selector",
              "google_password_selector",
              "google_password_next_selector",
              "google_identifier",
              "google_password",
          ]
        : [
              "url",
              "username_selector",
              "password_selector",
              "submit_selector",
              "username",
              "password",
          ];
    const missingFields = requiredFields.filter((field) => !loginConfig[field]);

    if (missingFields.length > 0) {
        throw new Error(
            `Konfigurasi login tidak lengkap. Field kosong: ${missingFields.join(", ")}.`,
        );
    }

    await delayRequest();
    await page.goto(loginConfig.url, {
        waitUntil: "domcontentloaded",
        timeout: navigationTimeoutMs,
    });
    if (googleLogin) {
        let authPage = page;
        const currentHost = new URL(page.url()).hostname.toLowerCase();
        const configuredLoginPath = new URL(loginConfig.url).pathname;
        const alreadyOnGoogle =
            currentHost === "accounts.google.com" ||
            currentHost.endsWith(".accounts.google.com") ||
            /\/(?:auth|oauth)\/google(?:\/|$)/i.test(configuredLoginPath);

        // login_url may itself redirect to Google's OAuth page. In that case, do not
        // search for the website's Google button on Google's page.
        if (!alreadyOnGoogle) {
            const loginPageUrl = page.url();
            const popupPromise = page
                .waitForEvent("popup", { timeout: 10_000 })
                .catch(() => null);
            const sameTabNavigationPromise = page
                .waitForURL((url) => url.toString() !== loginPageUrl, {
                    timeout: 10_000,
                })
                .then(() => null)
                .catch(() => null);
            await page.locator(loginConfig.google_button_selector).click();
            authPage =
                (await Promise.race([
                    popupPromise,
                    sameTabNavigationPromise,
                ])) ?? page;
        }
        const identifierInput = await findVisibleLocator(
            authPage,
            [
                loginConfig.google_identifier_selector,
                'input[type="email"]',
                'input[type="text"]',
                'input[name="identifier"]',
                "#identifierId",
            ],
            "kolom identitas Google",
        );
        await identifierInput.fill(loginConfig.google_identifier);
        const identifierNext = await findVisibleLocator(
            authPage,
            [loginConfig.google_identifier_next_selector, "#identifierNext"],
            "tombol lanjut setelah identitas Google",
        );
        await Promise.all([
            authPage
                .waitForLoadState("domcontentloaded", { timeout: 5000 })
                .catch(() => null),
            identifierNext.click(),
        ]);

        const passwordInput = await findVisibleLocator(
            authPage,
            [
                loginConfig.google_password_selector,
                'input[type="password"]',
                'input[name="Passwd"]',
            ],
            "kolom password Google",
        );
        await passwordInput.fill(loginConfig.google_password);
        const passwordNext = await findVisibleLocator(
            authPage,
            [loginConfig.google_password_next_selector, "#passwordNext"],
            "tombol lanjut setelah password Google",
        );
        await Promise.all([
            authPage
                .waitForLoadState("domcontentloaded", { timeout: 10_000 })
                .catch(() => null),
            passwordNext.click(),
        ]);
        await authPage.waitForTimeout(1000);
        const body = (
            await authPage
                .locator("body")
                .innerText()
                .catch(() => "")
        ).toLowerCase();
        if (
            /captcha|2-step verification|verify it.s you|verifikasi dua langkah/.test(
                body,
            )
        ) {
            throw new Error(
                "Google meminta CAPTCHA atau verifikasi tambahan yang tidak dapat diotomasi.",
            );
        }
        if (authPage !== page) {
            await authPage.close().catch(() => {});
        }
    } else {
        await page
            .locator(loginConfig.username_selector)
            .fill(loginConfig.username);
        await page
            .locator(loginConfig.password_selector)
            .fill(loginConfig.password);

        await Promise.all([
            page
                .waitForNavigation({
                    waitUntil: "domcontentloaded",
                    timeout: 5000,
                })
                .catch(() => null),
            page.locator(loginConfig.submit_selector).click(),
        ]);
    }

    await delayRequest();
    const response = await page.goto(targetUrl, {
        waitUntil: "domcontentloaded",
        timeout: navigationTimeoutMs,
    });

    if (isLoginPage(page.url(), loginConfig.url)) {
        throw new Error("Login tidak berhasil atau sesi tetap kedaluwarsa.");
    }

    await persistStorageState(context, storageStatePath);

    return response;
}

export async function crawlRun(pool, browser, run, workerId, saveRawIssue) {
    const baseUrl = new URL(run.base_url);
    const maxPages = Number(run.max_pages);
    const maxDepth = Number(run.max_depth);
    let delayMs = Number(run.request_delay_ms);
    const loginConfig = run.login_config;
    const secrets = [
        loginConfig?.username,
        loginConfig?.password,
        loginConfig?.google_identifier,
        loginConfig?.google_password,
    ].filter(Boolean);
    const safeUrl = (value) => sanitizeUrl(value, secrets);
    const safeRole =
        String(loginConfig?.role ?? "default")
            .replace(/[^a-z0-9_-]/gi, "_")
            .slice(0, 60) || "default";
    const storageStatePath = loginConfig
        ? join(
              projectRoot,
              "storage",
              "app",
              "private",
              "qa-sessions",
              `project-${run.project_id}`,
              `role-${safeRole}.json`,
          )
        : null;
    let hasStorageState = false;

    if (storageStatePath) {
        try {
            await access(storageStatePath);
            hasStorageState = true;
        } catch {
            hasStorageState = false;
        }
    }

    let context;
    try {
        context = await browser.newContext({
            ...(hasStorageState ? { storageState: storageStatePath } : {}),
            userAgent,
            viewport: { width: 1440, height: 1000 },
            ignoreHTTPSErrors: false,
        });
    } catch {
        if (storageStatePath) {
            await rm(storageStatePath, { force: true });
        }
        hasStorageState = false;
        context = await browser.newContext({
            userAgent,
            viewport: { width: 1440, height: 1000 },
            ignoreHTTPSErrors: false,
        });
    }

    const page = await context.newPage();
    let lastRequestAt = 0;
    let issueCounts = {};
    let pageCount = 0;

    const delayRequest = async () => {
        const remaining = delayMs - (Date.now() - lastRequestAt);
        if (remaining > 0) {
            await sleep(remaining);
        }
        lastRequestAt = Date.now();
    };

    try {
        const robots = run.respect_robots_txt
            ? await readRobots(context, baseUrl.toString(), delayRequest)
            : null;
        const robotsDelaySeconds = robots?.getCrawlDelay(userAgent);
        if (Number.isFinite(robotsDelaySeconds) && robotsDelaySeconds > 0) {
            delayMs = Math.max(delayMs, Math.ceil(robotsDelaySeconds * 1000));
        }

        if (loginConfig) {
            if (!hasStorageState) {
                await loginAndContinue(
                    page,
                    context,
                    loginConfig,
                    baseUrl.toString(),
                    delayRequest,
                    storageStatePath,
                );
            } else {
                await delayRequest();
                await page.goto(baseUrl.toString(), {
                    waitUntil: "domcontentloaded",
                    timeout: navigationTimeoutMs,
                });
                if (isLoginPage(page.url(), loginConfig.url)) {
                    await loginAndContinue(
                        page,
                        context,
                        loginConfig,
                        baseUrl.toString(),
                        delayRequest,
                        storageStatePath,
                    );
                }
            }
        }
        const queue = [
            { url: normalizedHttpUrl(baseUrl.toString()), depth: 0 },
        ];
        const visited = new Set();

        while (queue.length > 0 && pageCount < maxPages) {
            const current = queue.shift();
            if (!current?.url || visited.has(current.url)) {
                continue;
            }
            visited.add(current.url);

            if (robots && robots.isAllowed(current.url, userAgent) === false) {
                continue;
            }

            if (pageCount > 0 || lastRequestAt > 0) {
                await delayRequest();
            }

            const pageIssues = [];
            const addPageIssue = (issue) => pageIssues.push(issue);
            const onConsole = (message) => {
                if (["error", "warning"].includes(message.type())) {
                    addPageIssue({
                        type: "console_error",
                        message: sanitizeMessage(message.text(), secrets),
                        detail: { level: message.type() },
                    });
                }
            };
            const onPageError = (error) => {
                addPageIssue({
                    type: "console_error",
                    message: sanitizeMessage(
                        error.message || "JavaScript error",
                        secrets,
                    ),
                    detail: {
                        level: "error",
                        main_feature_failed: current.depth === 0,
                    },
                });
            };
            const onRequestFailed = (request) => {
                addPageIssue({
                    type: "failed_request",
                    message: "Request gagal dimuat.",
                    detail: {
                        url: safeUrl(request.url()),
                        reason: request.failure()?.errorText ?? "Unknown error",
                    },
                });
            };
            const onResponse = (response) => {
                if (
                    response.status() >= 400 &&
                    !response.request().isNavigationRequest()
                ) {
                    addPageIssue({
                        type: "failed_request",
                        message: `Request mengembalikan HTTP ${response.status()}.`,
                        detail: {
                            url: safeUrl(response.url()),
                            status: response.status(),
                        },
                    });
                }
            };

            page.on("console", onConsole);
            page.on("pageerror", onPageError);
            page.on("requestfailed", onRequestFailed);
            page.on("response", onResponse);

            let response = null;
            let finalUrl = current.url;
            let navigationError = null;

            try {
                response = await page.goto(current.url, {
                    waitUntil: "domcontentloaded",
                    timeout: navigationTimeoutMs,
                });
                finalUrl = normalizedHttpUrl(page.url()) ?? current.url;

                if (loginConfig && isLoginPage(finalUrl, loginConfig.url)) {
                    response = await loginAndContinue(
                        page,
                        context,
                        loginConfig,
                        current.url,
                        delayRequest,
                        storageStatePath,
                    );
                    finalUrl = normalizedHttpUrl(page.url()) ?? current.url;
                }

                await page
                    .waitForLoadState("networkidle", { timeout: 1500 })
                    .catch(() => {});
            } catch (error) {
                navigationError = error;
                addPageIssue({
                    type: /ERR_TOO_MANY_REDIRECTS|too many redirects|redirect loop/i.test(
                        String(error?.message ?? ""),
                    )
                        ? "redirect_loop"
                        : "failed_request",
                    message:
                        /ERR_TOO_MANY_REDIRECTS|too many redirects|redirect loop/i.test(
                            String(error?.message ?? ""),
                        )
                            ? "Navigasi tidak berhenti karena redirect berulang."
                            : "Halaman gagal dimuat.",
                    detail: { is_homepage: current.depth === 0 },
                });
            }

            const statusCode = response?.status() ?? null;
            const redirects = await redirectChain(response, secrets);
            if (statusCode !== null && statusCode >= 400) {
                addPageIssue({
                    type: "http_error",
                    message: `Halaman mengembalikan HTTP ${statusCode}.`,
                    detail: {
                        status: statusCode,
                        final_url: safeUrl(finalUrl),
                        is_homepage: current.depth === 0,
                    },
                });
            }

            let links = [];
            if (!navigationError) {
                links = await page.locator("a[href]").evaluateAll((anchors) =>
                    anchors.map((anchor) => ({
                        href: anchor.href,
                        text: (
                            anchor.innerText ||
                            anchor.getAttribute("aria-label") ||
                            ""
                        ).trim(),
                    })),
                );
            }

            const uniqueLinks = new Map();
            for (const link of links) {
                const normalized = normalizedHttpUrl(link.href);
                if (normalized && !uniqueLinks.has(normalized)) {
                    uniqueLinks.set(normalized, link.text);
                }
            }
            const linkChecks = [];

            for (const [link, linkText] of uniqueLinks) {
                const linkUrl = new URL(link);
                const isInternal = linkUrl.origin === baseUrl.origin;
                const isOAuthEndpoint =
                    /\/(?:auth|oauth|login)\/google(?:\/|$)/i.test(
                        linkUrl.pathname,
                    );

                // OAuth provider redirects are authentication plumbing, not product pages to crawl.
                if (isOAuthEndpoint) {
                    continue;
                }

                if (
                    isInternal &&
                    current.depth < maxDepth &&
                    !visited.has(link)
                ) {
                    queue.push({ url: link, depth: current.depth + 1 });
                }

                if (!isInternal) {
                    try {
                        if (!(await isPublicExternalUrl(link))) {
                            continue;
                        }
                    } catch {
                        continue;
                    }
                }

                const result = await inspectLink(
                    context,
                    link,
                    baseUrl.origin,
                    delayRequest,
                    secrets,
                );
                if (result) {
                    linkChecks.push({
                        type: result.redirectLoop
                            ? "redirect_loop"
                            : "broken_link",
                        message: result.status
                            ? `Link mengembalikan HTTP ${result.status}.`
                            : result.redirectLoop
                              ? "Link mengalami redirect berulang."
                              : "Link gagal dimuat.",
                        detail: {
                            target: safeUrl(link),
                            status: result.status,
                            external: !isInternal,
                            link_text: sanitizeMessage(linkText, secrets),
                        },
                    });
                }
            }

            const screenshotName = `${createHash("sha256").update(current.url).digest("hex").slice(0, 24)}.png`;
            let screenshotPath = `qa-runs/${run.id}/${screenshotName}`;
            const screenshotAbsolutePath = join(
                projectRoot,
                "storage",
                "app",
                "public",
                screenshotPath,
            );

            try {
                await mkdir(dirname(screenshotAbsolutePath), {
                    recursive: true,
                });
                await page.screenshot({
                    path: screenshotAbsolutePath,
                    fullPage: true,
                    timeout: 10_000,
                });
            } catch {
                screenshotPath = null;
                pageIssues.push({
                    type: "failed_request",
                    message: "Screenshot halaman gagal disimpan.",
                });
            }

            const [pageInsert] = await pool.execute(
                "INSERT INTO page_results (test_run_id, url, final_url, status_code, redirect_chain, screenshot_path, depth, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    run.id,
                    safeUrl(current.url),
                    safeUrl(finalUrl),
                    statusCode,
                    JSON.stringify(redirects),
                    screenshotPath,
                    current.depth,
                ],
            );
            const pageResultId = pageInsert.insertId;

            for (const issue of [...pageIssues, ...linkChecks]) {
                const issueUrl =
                    issue.detail?.url ?? issue.detail?.target ?? current.url;
                await saveRawIssue(run.id, {
                    page_result_id: pageResultId,
                    type: issue.type,
                    url: safeUrl(issueUrl),
                    status: issue.detail?.status ?? null,
                    message: issue.message,
                    detail: issue.detail ?? {},
                });
                issueCounts[issue.type] = (issueCounts[issue.type] ?? 0) + 1;
            }

            pageCount += 1;
            page.off("console", onConsole);
            page.off("pageerror", onPageError);
            page.off("requestfailed", onRequestFailed);
            page.off("response", onResponse);
        }

        const summary = {
            page_count: pageCount,
            issue_counts: issueCounts,
            total_issues: Object.values(issueCounts).reduce(
                (total, count) => total + count,
                0,
            ),
        };
        await pool.execute(
            "UPDATE test_runs SET status = 'done', finished_at = NOW(), summary = ?, updated_at = NOW() WHERE id = ?",
            [JSON.stringify(summary), run.id],
        );
        await pool.execute(
            "UPDATE worker_jobs SET status = 'done', locked_at = NULL, updated_at = NOW() WHERE test_run_id = ? AND worker_id = ?",
            [run.id, workerId],
        );
    } finally {
        await context.close();
    }
}
