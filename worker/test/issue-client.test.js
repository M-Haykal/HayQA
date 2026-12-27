import assert from "node:assert/strict";
import { createServer } from "node:http";
import { test } from "node:test";
import { createIssueClient } from "../src/issue-client.js";

test("issue client posts raw issue fields with worker bearer token", async (context) => {
    let receivedAuthorization;
    let receivedPayload;
    const server = createServer(async (request, response) => {
        receivedAuthorization = request.headers.authorization;
        const chunks = [];
        for await (const chunk of request) {
            chunks.push(chunk);
        }
        receivedPayload = JSON.parse(Buffer.concat(chunks).toString("utf8"));
        response.writeHead(201, { "content-type": "application/json" });
        response.end('{"id":1}');
    });
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    const address = server.address();

    context.after(async () => {
        await new Promise((resolve, reject) =>
            server.close((error) => (error ? reject(error) : resolve())),
        );
    });

    const saveIssue = createIssueClient({
        apiUrl: `http://127.0.0.1:${address.port}`,
        token: "test-only-secret-token",
    });
    await saveIssue(12, {
        page_result_id: 41,
        type: "http_error",
        url: "https://example.test/",
        status: 503,
        message: "HTTP 503",
        detail: { is_homepage: true },
    });

    assert.equal(receivedAuthorization, "Bearer test-only-secret-token");
    assert.deepEqual(receivedPayload, {
        page_result_id: 41,
        type: "http_error",
        url: "https://example.test/",
        status: 503,
        message: "HTTP 503",
        detail: { is_homepage: true },
    });
});

test("issue client reports HTTP rejection without exposing worker token", async () => {
    const secretToken = "test-only-secret-token";
    const saveIssue = createIssueClient({
        apiUrl: "http://127.0.0.1:1",
        token: secretToken,
        fetchImpl: async () => new Response(null, { status: 401 }),
    });

    await assert.rejects(
        saveIssue(12, { type: "http_error", message: "HTTP error" }),
        (error) => {
            assert.equal(error.message.includes(secretToken), false);
            return error.message.includes("HTTP 401");
        },
    );
});
