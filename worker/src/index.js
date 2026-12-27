import { randomUUID } from "node:crypto";
import mysql from "mysql2/promise";
import { chromium } from "playwright";
import { crawlRun } from "./crawler.js";
import { createIssueClient } from "./issue-client.js";
import { decryptLaravelEncryptedArray } from "./laravel-encryption.js";

const workerId = randomUUID();
const pollIntervalMs = Number(process.env.WORKER_POLL_INTERVAL_MS ?? 1000);
const saveRawIssue = createIssueClient({
    apiUrl: process.env.QA_WORKER_API_URL ?? process.env.APP_URL,
    token: process.env.QA_WORKER_TOKEN,
});
let shuttingDown = false;
const pool = mysql.createPool({
    host: process.env.DB_HOST ?? "127.0.0.1",
    port: Number(process.env.DB_PORT ?? 3306),
    database: process.env.DB_DATABASE,
    user: process.env.DB_USERNAME,
    password: process.env.DB_PASSWORD ?? "",
    waitForConnections: true,
    connectionLimit: 3,
    queueLimit: 0,
});

if (!process.env.DB_DATABASE || !process.env.DB_USERNAME) {
    throw new Error("DB_DATABASE dan DB_USERNAME harus diatur untuk worker.");
}

async function claimJob() {
    const connection = await pool.getConnection();

    try {
        await connection.beginTransaction();
        const [jobs] = await connection.query(
            "SELECT worker_jobs.id AS worker_job_id, worker_jobs.test_run_id, test_runs.id, test_runs.project_id, projects.base_url, projects.login_config, projects.max_pages, projects.max_depth, projects.request_delay_ms, projects.respect_robots_txt FROM worker_jobs INNER JOIN test_runs ON test_runs.id = worker_jobs.test_run_id INNER JOIN projects ON projects.id = test_runs.project_id WHERE worker_jobs.status = 'queued' AND test_runs.status = 'queued' ORDER BY worker_jobs.id LIMIT 1 FOR UPDATE",
        );

        if (jobs.length === 0) {
            await connection.commit();
            return null;
        }

        const job = jobs[0];
        await connection.execute(
            "UPDATE worker_jobs SET status = 'running', attempts = attempts + 1, worker_id = ?, locked_at = NOW(), updated_at = NOW() WHERE id = ?",
            [workerId, job.worker_job_id],
        );
        await connection.execute(
            "UPDATE test_runs SET status = 'running', started_at = COALESCE(started_at, NOW()), updated_at = NOW() WHERE id = ?",
            [job.test_run_id],
        );
        await connection.commit();

        return job;
    } catch (error) {
        await connection.rollback();
        throw error;
    } finally {
        connection.release();
    }
}

function safeErrorMessage(error, loginConfig) {
    let message = String(
        error?.message ?? error?.name ?? "WorkerError",
    ).replace(/https?:\/\/[^\s"'<>]+/gi, "[URL]");

    const configuredSecrets = [
        loginConfig?.username,
        loginConfig?.password,
        loginConfig?.google_identifier,
        loginConfig?.google_password,
        process.env.QA_WORKER_TOKEN,
        process.env.DB_PASSWORD,
        process.env.APP_KEY,
    ];

    for (const secret of configuredSecrets) {
        if (secret) {
            message = message.replaceAll(secret, "[redacted]");
            message = message.replaceAll(
                encodeURIComponent(secret),
                "[redacted]",
            );
        }
    }

    return message.slice(0, 500);
}

async function markRunFailed(runId, error, loginConfig) {
    const [pages] = await pool.execute(
        "SELECT COUNT(*) AS page_count FROM page_results WHERE test_run_id = ?",
        [runId],
    );
    const [issues] = await pool.execute(
        "SELECT type, COUNT(*) AS issue_count FROM issues WHERE test_run_id = ? GROUP BY type",
        [runId],
    );
    const issueCounts = Object.fromEntries(
        issues.map((issue) => [issue.type, Number(issue.issue_count)]),
    );
    const summary = {
        page_count: Number(pages[0].page_count),
        issue_counts: issueCounts,
        total_issues: Object.values(issueCounts).reduce(
            (total, count) => total + count,
            0,
        ),
        failure: safeErrorMessage(error, loginConfig),
    };

    await pool.execute(
        "UPDATE test_runs SET status = 'failed', finished_at = NOW(), summary = ?, updated_at = NOW() WHERE id = ?",
        [JSON.stringify(summary), runId],
    );
    await pool.execute(
        "UPDATE worker_jobs SET status = 'failed', last_error = ?, locked_at = NULL, updated_at = NOW() WHERE test_run_id = ? AND worker_id = ?",
        [safeErrorMessage(error, loginConfig), runId, workerId],
    );
}

async function processRun(browser, run) {
    let loginConfig = null;
    try {
        if (run.login_config) {
            loginConfig = decryptLaravelEncryptedArray(
                run.login_config,
                process.env.APP_KEY,
                process.env.APP_CIPHER ?? "AES-256-CBC",
            );
            run.login_config = loginConfig;
        }
        await crawlRun(pool, browser, run, workerId, saveRawIssue);
        console.log(`Run #${run.test_run_id} selesai.`);
    } catch (error) {
        try {
            await markRunFailed(run.test_run_id, error, loginConfig);
        } catch {
            // Hindari menulis rincian exception atau URL ke log worker.
        }
        console.error(
            `Run #${run.test_run_id} gagal: ${safeErrorMessage(error, loginConfig)}`,
        );
    }
}

async function main() {
    const browser = await chromium.launch({ headless: true });
    console.log(`QA Assistant worker aktif: ${workerId}`);

    try {
        while (!shuttingDown) {
            try {
                const run = await claimJob();

                if (run) {
                    console.log(`Run #${run.test_run_id} dimulai.`);
                    await processRun(browser, run);
                } else {
                    await new Promise((resolve) =>
                        setTimeout(resolve, pollIntervalMs),
                    );
                }
            } catch (error) {
                console.error(
                    `Worker gagal mengambil job (${error.name || "WorkerError"}).`,
                );
                await new Promise((resolve) =>
                    setTimeout(resolve, pollIntervalMs),
                );
            }
        }
    } finally {
        await browser.close();
        await pool.end();
    }
}

for (const signal of ["SIGINT", "SIGTERM"]) {
    process.on(signal, () => {
        shuttingDown = true;
    });
}

main().catch(async (error) => {
    console.error(`Worker berhenti (${error.name || "WorkerError"}).`);
    console.error(`Penyebab: ${safeErrorMessage(error, null)}`);
    await pool.end();
    process.exitCode = 1;
});
