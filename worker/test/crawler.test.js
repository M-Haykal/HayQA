import assert from "node:assert/strict";
import { createCipheriv, createHash, createHmac } from "node:crypto";
import { createServer } from "node:http";
import { access, readFile, rm } from "node:fs/promises";
import { join } from "node:path";
import { test } from "node:test";
import { chromium } from "playwright";
import { crawlRun } from "../src/crawler.js";
import { decryptLaravelEncryptedArray } from "../src/laravel-encryption.js";

test("worker decrypts Laravel encrypted JSON with the application key", () => {
    const key = Buffer.alloc(32, 7);
    const iv = Buffer.alloc(16, 3);
    const plainText = JSON.stringify({
        role: "reviewer",
        username: "qa-user",
        password: "secret-value",
    });
    const cipher = createCipheriv("aes-256-cbc", key, iv);
    const value = Buffer.concat([
        cipher.update(plainText, "utf8"),
        cipher.final(),
    ]).toString("base64");
    const encodedIv = iv.toString("base64");
    const mac = createHmac("sha256", key)
        .update(`${encodedIv}${value}`)
        .digest("hex");
    const encryptedValue = Buffer.from(
        JSON.stringify({ iv: encodedIv, value, mac, tag: "" }),
    ).toString("base64");

    assert.deepEqual(
        decryptLaravelEncryptedArray(
            encryptedValue,
            `base64:${key.toString("base64")}`,
        ),
        { role: "reviewer", username: "qa-user", password: "secret-value" },
    );
    assert.throws(
        () =>
            decryptLaravelEncryptedArray(
                `${encryptedValue.slice(0, -4)}AAAA`,
                `base64:${key.toString("base64")}`,
            ),
        /Konfigurasi login tidak dapat didekripsi/,
    );
});

test("crawler saves bounded page results, a broken link, a console error, and a screenshot", async (context) => {
    const server = createServer((request, response) => {
        if (request.url === "/robots.txt") {
            response.writeHead(200, { "content-type": "text/plain" });
            response.end(["User-agent: *", "Disallow: /hidden"].join("\n"));
            return;
        }

        if (request.url === "/broken") {
            response.writeHead(404, { "content-type": "text/plain" });
            response.end("not found");
            return;
        }

        if (request.url === "/child") {
            response.writeHead(200, { "content-type": "text/html" });
            response.end("<title>Child</title><h1>Child page</h1>");
            return;
        }

        response.writeHead(200, { "content-type": "text/html" });
        response.end(
            '<title>Home</title><h1>Home</h1><script>console.error("expected console issue")</script><a href="/hidden">Robots blocked</a><a href="/broken">Broken</a><a href="/child">Child</a>',
        );
    });

    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const address = server.address();
    const runId = `test-${Date.now()}`;
    const screenshotDirectory = join(
        process.cwd(),
        "..",
        "storage",
        "app",
        "public",
        "qa-runs",
        runId,
    );
    const browser = await chromium.launch({ headless: true });
    const insertedPages = [];
    const insertedIssues = [];
    const updates = [];
    let nextPageId = 1;
    const pool = {
        async execute(query, values) {
            if (query.startsWith("INSERT INTO page_results")) {
                insertedPages.push({ id: nextPageId, values });
                nextPageId += 1;
                return [{ insertId: nextPageId - 1 }];
            }
            updates.push(query);
            return [{}];
        },
    };

    context.after(async () => {
        await browser.close();
        await new Promise((resolve, reject) =>
            server.close((error) => (error ? reject(error) : resolve())),
        );
        await rm(screenshotDirectory, { recursive: true, force: true });
    });

    await crawlRun(
        pool,
        browser,
        {
            id: runId,
            base_url: `http://127.0.0.1:${address.port}/`,
            max_pages: 2,
            max_depth: 1,
            request_delay_ms: 1,
            respect_robots_txt: true,
        },
        "test-worker",
        async (issueRunId, issue) =>
            insertedIssues.push({ runId: issueRunId, ...issue }),
    );

    assert.equal(insertedPages.length, 2);
    assert.ok(insertedPages.some((page) => page.values[3] === 404));
    assert.ok(
        insertedIssues.some(
            (issue) =>
                issue.type === "broken_link" &&
                issue.detail.link_text === "Broken",
        ),
    );
    assert.ok(
        insertedIssues.some(
            (issue) =>
                issue.type === "console_error" &&
                issue.detail.level === "error",
        ),
    );
    assert.ok(insertedIssues.every((issue) => issue.page_result_id));
    assert.ok(updates.some((query) => query.includes("status = 'done'")));
    const screenshotName = `${createHash("sha256").update(`http://127.0.0.1:${address.port}/`).digest("hex").slice(0, 24)}.png`;
    await assert.doesNotReject(
        access(join(screenshotDirectory, screenshotName)),
    );
});

test("worker saves a role session and logs in again after that session expires", async (context) => {
    let currentSession = "session-1";
    let loginCount = 0;
    const server = createServer((request, response) => {
        const cookie = request.headers.cookie ?? "";
        const isAuthenticated = cookie.includes(`qa_session=${currentSession}`);

        if (request.url === "/robots.txt") {
            response.writeHead(200, { "content-type": "text/plain" });
            response.end("User-agent: *");
            return;
        }

        if (request.url === "/login" && request.method === "POST") {
            loginCount += 1;
            currentSession = `session-${loginCount}`;
            response.writeHead(302, {
                location: "/",
                "set-cookie": `qa_session=${currentSession}; Path=/; HttpOnly; SameSite=Lax`,
            });
            response.end();
            return;
        }

        if (request.url === "/login") {
            response.writeHead(200, { "content-type": "text/html" });
            response.end(
                '<form method="post"><input id="username"><input id="password" type="password"><button id="submit" type="submit">Login</button></form>',
            );
            return;
        }

        if (request.url === "/" && isAuthenticated) {
            response.writeHead(200, { "content-type": "text/html" });
            response.end("<h1>Protected page</h1>");
            return;
        }

        response.writeHead(302, { location: "/login" });
        response.end();
    });

    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const address = server.address();
    const projectId = `test-${Date.now()}`;
    const sessionDirectory = join(
        process.cwd(),
        "..",
        "storage",
        "app",
        "private",
        "qa-sessions",
        `project-${projectId}`,
    );
    const browser = await chromium.launch({ headless: true });
    const pool = {
        async execute() {
            return [{ insertId: 1 }];
        },
    };
    const run = {
        id: projectId,
        project_id: projectId,
        base_url: `http://127.0.0.1:${address.port}/`,
        max_pages: 1,
        max_depth: 1,
        request_delay_ms: 1,
        respect_robots_txt: true,
        login_config: {
            role: "reviewer",
            url: `http://127.0.0.1:${address.port}/login`,
            username_selector: "#username",
            password_selector: "#password",
            submit_selector: "#submit",
            username: "qa-user",
            password: "private-password",
        },
    };

    context.after(async () => {
        await browser.close();
        await new Promise((resolve, reject) =>
            server.close((error) => (error ? reject(error) : resolve())),
        );
        await rm(sessionDirectory, { recursive: true, force: true });
        await rm(
            join(
                process.cwd(),
                "..",
                "storage",
                "app",
                "public",
                "qa-runs",
                projectId,
            ),
            { recursive: true, force: true },
        );
    });

    await crawlRun(pool, browser, run, "test-worker", async () => {});
    assert.equal(loginCount, 1);
    const storageState = await readFile(
        join(sessionDirectory, "role-reviewer.json"),
        "utf8",
    );
    assert.equal(storageState.includes("private-password"), false);

    currentSession = "revoked-session";
    await crawlRun(pool, browser, run, "test-worker", async () => {});

    assert.equal(loginCount, 2);
});

test("worker completes a Google-style identifier and password flow and stores the session", async (context) => {
    let loginCount = 0;
    let currentSession = "google-session-1";
    const server = createServer((request, response) => {
        const cookie = request.headers.cookie ?? "";
        const authenticated = cookie.includes(`qa_session=${currentSession}`);

        if (request.url === "/robots.txt") {
            response.writeHead(200, { "content-type": "text/plain" });
            response.end("User-agent: *");
            return;
        }
        if (request.url === "/login") {
            response.writeHead(200, { "content-type": "text/html" });
            response.end(
                "<button id=\"google\" onclick=\"window.open('/auth/google', 'google-login')\">Continue with Google</button>",
            );
            return;
        }
        if (request.url === "/auth/google" && request.method === "GET") {
            response.writeHead(200, { "content-type": "text/html" });
            response.end(
                '<form method="post" action="/google/identifier"><input id="identifier"><button id="identifierNext">Next</button></form>',
            );
            return;
        }
        if (request.url === "/google/identifier" && request.method === "POST") {
            request.resume();
            request.on("end", () => {
                response.writeHead(200, { "content-type": "text/html" });
                response.end(
                    '<form method="post" action="/google/password"><input id="password" type="password"><button id="passwordNext">Next</button></form>',
                );
            });
            return;
        }
        if (request.url === "/google/password" && request.method === "POST") {
            loginCount += 1;
            currentSession = `google-session-${loginCount}`;
            request.resume();
            request.on("end", () => {
                response.writeHead(302, {
                    location: "/",
                    "set-cookie": `qa_session=${currentSession}; Path=/; HttpOnly; SameSite=Lax`,
                });
                response.end();
            });
            return;
        }
        if (request.url === "/" && authenticated) {
            response.writeHead(200, { "content-type": "text/html" });
            response.end("<h1>Authenticated</h1>");
            return;
        }
        response.writeHead(302, { location: "/login" });
        response.end();
    });

    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const address = server.address();
    const projectId = `google-test-${Date.now()}`;
    const sessionDirectory = join(
        process.cwd(),
        "..",
        "storage",
        "app",
        "private",
        "qa-sessions",
        `project-${projectId}`,
    );
    const browser = await chromium.launch({ headless: true });
    const pool = {
        async execute() {
            return [{ insertId: 1 }];
        },
    };
    const run = {
        id: projectId,
        project_id: projectId,
        base_url: `http://127.0.0.1:${address.port}/`,
        max_pages: 1,
        max_depth: 0,
        request_delay_ms: 1,
        respect_robots_txt: true,
        login_config: {
            method: "google",
            role: "reviewer",
            url: `http://127.0.0.1:${address.port}/login`,
            google_button_selector: "#google",
            google_identifier_selector: "#identifier",
            google_identifier_next_selector: "#VfPpkd-RLmnJb",
            google_password_selector: 'input[type"password"]',
            google_password_next_selector: "#VfPpkd-RLmnJb",
            google_identifier: "qa-phone-number",
            google_password: "private-google-password",
        },
    };

    context.after(async () => {
        await browser.close();
        await new Promise((resolve, reject) =>
            server.close((error) => (error ? reject(error) : resolve())),
        );
        await rm(sessionDirectory, { recursive: true, force: true });
        await rm(
            join(
                process.cwd(),
                "..",
                "storage",
                "app",
                "public",
                "qa-runs",
                projectId,
            ),
            { recursive: true, force: true },
        );
    });

    await crawlRun(pool, browser, run, "test-worker", async () => {});
    assert.equal(loginCount, 1);
    const storageState = await readFile(
        join(sessionDirectory, "role-reviewer.json"),
        "utf8",
    );
    assert.equal(storageState.includes("private-google-password"), false);

    // URL login can itself redirect to the Google identifier page.
    await rm(sessionDirectory, { recursive: true, force: true });
    run.login_config.url = `http://127.0.0.1:${address.port}/auth/google`;
    await crawlRun(pool, browser, run, "test-worker", async () => {});
    assert.equal(loginCount, 2);
});
