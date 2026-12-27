<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan QA {{ $projectName }}</title>
    <style>
        @page { margin: 25mm 16mm 24mm; }
        body { color: #1c2733; font-family: "DejaVu Sans", sans-serif; font-size: 9px; line-height: 1.5; }
        h1 { color: #111827; font-size: 28px; margin: 12px 0 5px; }
        h2 { border-bottom: 1px solid #cbd5e1; color: #1f3a5b; font-size: 15px; margin: 20px 0 8px; padding-bottom: 5px; }
        h3 { font-size: 11px; margin: 0 0 4px; }
        p { margin: 3px 0; }
        .brand { color: #4f46e5; font-size: 10px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; }
        .cover { page-break-after: always; }
        .cover-box { border-left: 5px solid #4f46e5; margin-top: 42px; padding: 8px 0 8px 14px; }
        .cover-title { color: #64748b; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; }
        .meta { color: #475569; font-size: 9px; }
        .muted { color: #64748b; }
        .table { border-collapse: collapse; width: 100%; }
        .table th, .table td { border: 1px solid #d8dee8; padding: 6px 7px; text-align: left; vertical-align: top; }
        .table th { background: #eef2ff; color: #243b5a; font-size: 8px; text-transform: uppercase; }
        .metric { background: #f8fafc; font-size: 13px; font-weight: bold; }
        .pill { font-size: 8px; font-weight: bold; text-transform: uppercase; }
        .high { color: #b91c1c; }
        .medium { color: #a16207; }
        .low { color: #475569; }
        .issue { border: 1px solid #d8dee8; margin: 10px 0; padding: 9px; }
        .issue-title { font-size: 11px; font-weight: bold; }
        .fix { background: #eef2ff; margin-top: 6px; padding: 7px; }
        .label { color: #64748b; font-size: 7px; font-weight: bold; text-transform: uppercase; }
        .detail { background: #f8fafc; font-family: "DejaVu Sans Mono", monospace; font-size: 7px; margin-top: 5px; padding: 6px; white-space: pre-wrap; word-wrap: break-word; }
        .url { word-wrap: break-word; }
        .appendix { page-break-before: always; }
        .screenshot { height: auto; max-height: 165mm; max-width: 100%; }
        .screenshot-entry { page-break-inside: avoid; margin: 12px 0 18px; }
        .empty { background: #f8fafc; color: #64748b; padding: 9px; }
    </style>
</head>
<body>
    <section class="cover">
        <p class="brand">QA Assistant · Laporan Pengujian</p>
        <div class="cover-box">
            <p class="cover-title">Website quality report</p>
            <h1>{{ $projectName }}</h1>
            <p class="url">{{ $baseUrl }}</p>
        </div>

        <h2>Informasi run</h2>
        <table class="table">
            <tr><th style="width: 30%">Status</th><td>{{ strtoupper($testRun->status) }}</td></tr>
            <tr><th>Run ID</th><td>#{{ $testRun->id }}</td></tr>
            <tr><th>Mulai</th><td>{{ $testRun->started_at?->format('d-m-Y H:i:s') ?? 'Belum dimulai' }}</td></tr>
            <tr><th>Selesai</th><td>{{ $testRun->finished_at?->format('d-m-Y H:i:s') ?? 'Belum selesai' }}</td></tr>
            <tr><th>Durasi</th><td>{{ $durationSeconds !== null ? $durationSeconds.' detik' : '—' }}</td></tr>
        </table>
        <p class="meta" style="margin-top: 22px">Dicetak {{ $printedAt->format('d-m-Y H:i') }}</p>
    </section>

    <h2>Ringkasan</h2>
    <table class="table">
        <tr><th>Halaman diperiksa</th><th>Total issue</th><th>High</th><th>Medium</th><th>Low</th></tr>
        <tr>
            <td class="metric">{{ $pages->count() }}</td>
            <td class="metric">{{ $issues->count() }}</td>
            <td class="metric high">{{ $severityCounts->get('high', 0) }}</td>
            <td class="metric medium">{{ $severityCounts->get('medium', 0) }}</td>
            <td class="metric low">{{ $severityCounts->get('low', 0) }}</td>
        </tr>
    </table>

    <h2>Issue per type</h2>
    @if ($issueCounts->isEmpty())
        <p class="empty">Tidak ada issue pada run ini.</p>
    @else
        <table class="table">
            <tr><th>Type</th><th style="width: 25%">Jumlah</th></tr>
            @foreach ($issueCounts as $type => $count)
                <tr><td>{{ str($type)->replace('_', ' ')->title() }}</td><td>{{ $count }}</td></tr>
            @endforeach
        </table>
    @endif

    <h2>Daftar issue</h2>
    @foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $severity => $label)
        <h3 class="{{ $severity }}">Severity {{ $label }} ({{ $issueGroups[$severity]->count() }})</h3>
        @forelse ($issueGroups[$severity] as $issue)
            <article class="issue">
                <table class="table">
                    <tr><th style="width: 25%">Judul</th><td><span class="issue-title">{{ $issue['title'] }}</span></td></tr>
                    <tr><th>Type / severity</th><td>{{ str($issue['type'])->replace('_', ' ')->title() }} · <span class="{{ $severity }}">{{ $label }}</span></td></tr>
                    <tr><th>Halaman</th><td class="url">{{ $issue['page_url'] }}</td></tr>
                    <tr><th>Penjelasan</th><td>{{ $issue['explanation'] }}</td></tr>
                    <tr><th>Saran perbaikan</th><td>{{ $issue['suggested_fix'] }}</td></tr>
                    <tr><th>Expected</th><td>{{ $issue['expected'] }}</td></tr>
                    <tr><th>Actual</th><td>{{ $issue['actual'] }}</td></tr>
                    @if ($issue['detail'] !== [])
                        <tr><th>Detail teknis</th><td class="detail">{{ json_encode($issue['detail'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</td></tr>
                    @endif
                </table>
            </article>
        @empty
            <p class="empty">Tidak ada issue dengan severity {{ strtolower($label) }}.</p>
        @endforelse
    @endforeach

    @if ($screenshots->isNotEmpty())
        <section class="appendix">
            <h2>Lampiran screenshot</h2>
            <p class="muted">Screenshot disertakan untuk halaman yang memiliki issue.</p>
            @foreach ($screenshots as $screenshot)
                <div class="screenshot-entry">
                    <p class="url"><strong>{{ $screenshot['url'] }}</strong></p>
                    @foreach ($screenshot['issue_titles'] as $title)
                        <p class="muted">Issue: {{ $title }}</p>
                    @endforeach
                    <img class="screenshot" src="{{ $screenshot['screenshot'] }}" alt="Screenshot halaman dengan issue">
                </div>
            @endforeach
        </section>
    @endif
</body>
</html>
