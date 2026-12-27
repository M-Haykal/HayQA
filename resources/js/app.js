import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('runReport', (statusUrl) => ({
    report: null,
    loading: true,
    error: null,
    timer: null,
    refreshing: false,
    search: '',
    issueFilter: 'all',
    severityFilter: 'all',
    pageFilter: 'all',

    visibleIssues(page) {
        return page.issues.filter((issue) => {
            return (this.issueFilter === 'all' || issue.type === this.issueFilter)
                && (this.severityFilter === 'all' || issue.severity === this.severityFilter);
        });
    },

    get visiblePages() {
        const search = this.search.trim().toLowerCase();

        return (this.report?.pages ?? []).filter((page) => {
            const matchesSearch = !search || `${page.url} ${page.final_url ?? ''}`.toLowerCase().includes(search);
            const matchesIssue = this.visibleIssues(page).length > 0 || (this.issueFilter === 'all' && this.severityFilter === 'all');
            const matchesPage = this.pageFilter === 'all'
                || (this.pageFilter === 'issues' && this.visibleIssues(page).length > 0)
                || (this.pageFilter === 'clean' && this.visibleIssues(page).length === 0)
                || (this.pageFilter === 'http_errors' && page.status_code >= 400);

            return matchesSearch && matchesIssue && matchesPage;
        });
    },

    start() {
        this.refresh();
        this.timer = setInterval(() => this.refresh(), 5000);
    },

    destroy() {
        if (this.timer) {
            clearInterval(this.timer);
        }
    },

    async refresh() {
        if (this.refreshing) {
            return;
        }

        this.refreshing = true;

        try {
            const response = await fetch(statusUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });

            if (!response.ok) {
                throw new Error('Laporan tidak bisa dimuat.');
            }

            this.report = await response.json();
            this.error = null;

            if (['done', 'failed'].includes(this.report.status) && this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        } catch (error) {
            this.error = error.message;
        } finally {
            this.loading = false;
            this.refreshing = false;
        }
    },
}));

Alpine.start();
