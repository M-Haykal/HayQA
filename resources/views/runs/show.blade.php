@extends('layouts.app', ['title' => 'Run #' . $testRun->id . ' · ' . $project->name])

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
        <a href="{{ route('projects.show', $project) }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← {{ $project->name }}</a>
        <h1 class="mt-2 text-3xl font-bold">Run #{{ $testRun->id }}</h1>
        <p class="mt-1 break-all text-sm text-slate-500">{{ $project->base_url }}</p>
        </div>
        @if (in_array($testRun->status, ['done', 'failed'], true))
            <div x-data="{ ready: @js($pdfReady), state: @js($testRun->report_pdf_status) }"
                x-init="if (!ready) { const timer = setInterval(async () => { try { const response = await fetch(@js(route('runs.pdf.status', $testRun)), { headers: { Accept: 'application/json' } }); const result = await response.json(); state = result.status; ready = result.ready; if (ready || state === 'failed') clearInterval(timer); } catch {} }, 5000); }">
                <a x-show="ready" href="{{ route('runs.scoped-pdf', [$project, $testRun]) }}" class="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-slate-500 focus:ring-offset-2">
                    <span aria-hidden="true">↓</span> Unduh laporan PDF
                </a>
                <span x-show="!ready" x-cloak class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-600">
                    <span x-text="state === 'failed' ? 'PDF gagal dibuat · muat ulang untuk mencoba lagi' : 'PDF sedang disiapkan…'"></span>
                </span>
            </div>
        @endif
    </div>

    <section x-data="runReport(@js(route('runs.status', [$project, $testRun])))" x-init="start()" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-4">
            <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-600">
                <p>Mulai: <span class="font-medium text-slate-900" x-text="report?.started_at ? new Date(report.started_at).toLocaleString('id-ID') : 'Belum dimulai'"></span></p>
                <p>Selesai: <span class="font-medium text-slate-900" x-text="report?.finished_at ? new Date(report.finished_at).toLocaleString('id-ID') : '—'"></span></p>
                <p>Durasi: <span class="font-medium text-slate-900" x-text="report?.duration_seconds !== null && report?.duration_seconds !== undefined ? `${report.duration_seconds} detik` : '—'"></span></p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wide"
                :class="{
                    'bg-emerald-50 text-emerald-700': report?.status === 'done',
                    'bg-rose-50 text-rose-700': report?.status === 'failed',
                    'bg-indigo-50 text-indigo-700': report?.status === 'running',
                    'bg-amber-50 text-amber-700': !report || report.status === 'queued'
                }"
                x-text="report?.status ?? '{{ $testRun->status }}'"></span>
        </div>

        <div x-show="error" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" x-text="error"></div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8">
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Halaman</p><p class="mt-2 text-2xl font-bold" x-text="`${report?.summary?.page_count ?? 0} / ${report?.crawl_limits?.max_pages ?? '—'}`"></p><p class="mt-1 text-xs text-slate-500">batas halaman</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total issue</p><p class="mt-2 text-2xl font-bold" x-text="report?.summary?.total_issues ?? 0"></p><p class="mt-1 text-xs text-slate-500">di semua halaman</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Broken link</p><p class="mt-2 text-2xl font-bold text-rose-700" x-text="report?.summary?.issue_counts?.broken_link ?? 0"></p><p class="mt-1 text-xs text-slate-500">internal dan eksternal</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Console error</p><p class="mt-2 text-2xl font-bold text-rose-700" x-text="report?.summary?.issue_counts?.console_error ?? 0"></p><p class="mt-1 text-xs text-slate-500">error JavaScript</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Request gagal</p><p class="mt-2 text-2xl font-bold text-amber-700" x-text="report?.summary?.issue_counts?.failed_request ?? 0"></p><p class="mt-1 text-xs text-slate-500">resource tidak termuat</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">HTTP error</p><p class="mt-2 text-2xl font-bold text-rose-700" x-text="report?.summary?.issue_counts?.http_error ?? 0"></p><p class="mt-1 text-xs text-slate-500">halaman 4xx / 5xx</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Redirect loop</p><p class="mt-2 text-2xl font-bold text-rose-700" x-text="report?.summary?.issue_counts?.redirect_loop ?? 0"></p><p class="mt-1 text-xs text-slate-500">redirect tak berujung</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-slate-500">Kedalaman</p><p class="mt-2 text-2xl font-bold" x-text="report?.crawl_limits?.max_depth ?? '—'"></p><p class="mt-1 text-xs text-slate-500">batas crawl</p></div>
        </div>

        <div x-show="loading && !report" x-cloak class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Memuat hasil run…</div>
        <div x-show="report?.status === 'queued' || report?.status === 'running'" class="flex items-center gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900">
            <span class="size-2 animate-pulse rounded-full bg-indigo-600"></span>
            <span>Run sedang diproses. Halaman dan issue baru akan muncul otomatis; pembaruan setiap lima detik.</span>
        </div>
        <div x-show="report?.status === 'failed'" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
            <p class="font-semibold">Run gagal.</p>
            <p class="mt-1" x-text="report?.summary?.failure ?? 'Periksa status worker dan koneksi database.'"></p>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(220px,1fr)_190px_160px_180px_auto] lg:items-end">
                    <label class="block text-sm font-medium text-slate-700">Cari URL
                        <input x-model.debounce.200ms="search" type="search" placeholder="Cari URL halaman…" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Kategori issue
                        <select x-model="issueFilter" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">Semua kategori</option>
                            <option value="broken_link">Broken link</option>
                            <option value="console_error">Console error</option>
                            <option value="failed_request">Request gagal</option>
                            <option value="http_error">HTTP error</option>
                            <option value="redirect_loop">Redirect loop</option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Severity
                        <select x-model="severityFilter" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">Semua severity</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">Halaman
                        <select x-model="pageFilter" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="all">Semua halaman</option>
                            <option value="issues">Ada issue</option>
                            <option value="clean">Tanpa issue</option>
                            <option value="http_errors">HTTP 4xx / 5xx</option>
                        </select>
                    </label>
                    <button type="button" @click="search = ''; issueFilter = 'all'; severityFilter = 'all'; pageFilter = 'all'" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset filter</button>
                </div>
                <p class="mt-3 text-xs text-slate-500"><span x-text="visiblePages.length"></span> dari <span x-text="report?.pages?.length ?? 0"></span> halaman ditampilkan</p>
            </div>

            <template x-for="page in visiblePages" :key="page.id">
                <article class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="break-all font-semibold text-slate-900" x-text="page.url"></p>
                            <p class="mt-1 break-all text-sm text-slate-500"><span x-text="page.final_url || 'URL akhir tidak tersedia'"></span> · kedalaman <span x-text="page.depth"></span></p>
                        </div>
                        <span class="w-fit rounded-full px-3 py-1 text-sm font-semibold"
                            :class="page.status_code >= 400 ? 'bg-rose-50 text-rose-700' : (page.status_code ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700')"
                            x-text="page.status_code ?? 'Gagal dimuat'"></span>
                    </div>
                    <div class="grid gap-5 p-5 lg:grid-cols-[minmax(0,1fr)_280px]">
                        <div>
                            <p class="text-sm font-semibold">Issue pada halaman ini (<span x-text="visibleIssues(page).length"></span>)</p>
                            <ul x-show="visibleIssues(page).length" class="mt-3 space-y-3">
                                <template x-for="issue in visibleIssues(page)" :key="issue.id">
                                    <li x-data="{ detailsOpen: false }" class="rounded-lg border border-slate-200 p-4">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold uppercase text-slate-700" x-text="issue.type.replaceAll('_', ' ')"></span>
                                            <span class="rounded-full px-2.5 py-1 text-xs font-bold uppercase"
                                                :class="{ 'bg-rose-100 text-rose-800': issue.severity === 'high', 'bg-amber-100 text-amber-800': issue.severity === 'medium', 'bg-slate-100 text-slate-700': issue.severity === 'low' }"
                                                x-text="issue.severity"></span>
                                            <span x-show="issue.ai_enriched" class="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-semibold text-violet-800">Saran AI Gemini</span>
                                        </div>
                                        <h3 class="mt-2 break-words font-semibold text-slate-900" x-text="issue.title"></h3>
                                        <p class="mt-2 text-sm text-slate-700" x-text="issue.explanation"></p>
                                        <div class="mt-3 rounded-lg bg-indigo-50 p-3 text-sm text-indigo-950">
                                            <p class="font-semibold">Saran perbaikan</p>
                                            <p class="mt-1" x-text="issue.suggested_fix"></p>
                                        </div>
                                        <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                                            <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Expected</dt><dd class="mt-1 whitespace-pre-wrap text-sm text-slate-800" x-text="issue.expected || '—'"></dd></div>
                                            <div class="rounded-lg bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Actual</dt><dd class="mt-1 whitespace-pre-wrap text-sm text-slate-800" x-text="issue.actual || issue.message"></dd></div>
                                        </dl>
                                        <button type="button" @click="detailsOpen = !detailsOpen" class="mt-3 text-xs font-semibold text-indigo-700 hover:text-indigo-900" x-text="detailsOpen ? 'Sembunyikan detail teknis' : 'Tampilkan detail teknis'"></button>
                                        <pre x-show="detailsOpen" x-cloak class="mt-2 max-h-64 overflow-auto rounded-lg bg-slate-950 p-3 text-xs text-slate-100" x-text="JSON.stringify(issue.detail ?? {}, null, 2)"></pre>
                                    </li>
                                </template>
                            </ul>
                            <p x-show="!visibleIssues(page).length" class="mt-2 text-sm text-emerald-700">Tidak ada issue yang cocok dengan filter pada halaman ini.</p>
                            <div x-show="page.redirect_chain.length" class="mt-4 rounded-lg bg-slate-50 p-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Rantai redirect</p>
                                <ol class="mt-2 space-y-1 text-xs text-slate-600">
                                    <template x-for="(redirect, index) in page.redirect_chain" :key="index">
                                        <li><span class="font-semibold" x-text="redirect.status"></span><span class="mx-1">→</span><span class="break-all" x-text="redirect.url"></span></li>
                                    </template>
                                </ol>
                            </div>
                        </div>
                        <a x-show="page.screenshot_url" :href="page.screenshot_url" target="_blank" rel="noopener" class="block h-fit overflow-hidden rounded-lg border border-slate-200">
                            <img :src="page.screenshot_url" alt="Screenshot halaman" loading="lazy" class="h-auto w-full object-cover">
                            <span class="block border-t border-slate-100 px-3 py-2 text-center text-xs font-medium text-indigo-700">Buka screenshot ukuran penuh</span>
                        </a>
                    </div>
                </article>
            </template>

            <div x-show="report?.pages?.length && !visiblePages.length" class="rounded-xl border border-slate-200 bg-white p-8 text-center">
                <p class="font-semibold text-slate-800">Tidak ada halaman yang cocok dengan filter.</p>
                <p class="mt-1 text-sm text-slate-500">Ubah kata pencarian atau reset filter.</p>
            </div>
            <div x-show="report?.status === 'done' && !(report?.pages?.length)" class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Tidak ada halaman yang bisa di-crawl.</div>
        </div>
    </section>
@endsection
