export function createIssueClient({ apiUrl, token, fetchImpl = fetch }) {
    if (!apiUrl || !token) {
        throw new Error("QA_WORKER_API_URL dan QA_WORKER_TOKEN harus diatur.");
    }

    return async function saveRawIssue(runId, rawIssue) {
        const endpoint = new URL(
            `/api/worker/runs/${encodeURIComponent(runId)}/issues`,
            apiUrl,
        );
        const response = await fetchImpl(endpoint, {
            method: "POST",
            headers: {
                accept: "application/json",
                authorization: `Bearer ${token}`,
                "content-type": "application/json",
            },
            body: JSON.stringify({
                page_result_id: rawIssue.page_result_id ?? null,
                type: rawIssue.type,
                url: rawIssue.url ?? null,
                status: rawIssue.status ?? null,
                message: rawIssue.message,
                detail: rawIssue.detail ?? {},
            }),
        });

        if (!response.ok) {
            throw new Error(
                `Laravel menolak penyimpanan issue (HTTP ${response.status}).`,
            );
        }
    };
}
