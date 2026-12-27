@extends('layouts.app', ['title' => $project->name . ' · QA Assistant'])

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('projects.index') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Semua project</a>
            <h1 class="mt-2 text-3xl font-bold">{{ $project->name }}</h1>
            <p class="mt-1 break-all text-slate-600">{{ $project->base_url }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('projects.edit', $project) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium hover:bg-slate-50">Edit</a>
            <form method="POST" action="{{ route('projects.run', $project) }}">
                @csrf
                <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Jalankan</button>
            </form>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-sm text-slate-500">Batas halaman</p><p class="mt-1 text-xl font-semibold">{{ $project->max_pages }}</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-sm text-slate-500">Batas kedalaman</p><p class="mt-1 text-xl font-semibold">{{ $project->max_depth }}</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-sm text-slate-500">Jeda request</p><p class="mt-1 text-xl font-semibold">{{ number_format($project->request_delay_ms) }} ms</p></div>
    </div>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div><h2 class="font-semibold">Riwayat run</h2><p class="mt-1 text-xs text-slate-500">20 run terbaru</p></div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $runs->count() }} run</span>
        </div>
        @forelse ($runs as $run)
            <a href="{{ route('runs.show', [$project, $run]) }}" class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 last:border-0 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-semibold text-slate-900">Run #{{ $run->id }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ $run->created_at->format('Y-m-d H:i') }} · {{ $run->page_results_count }} halaman · {{ $run->issues_count }} issue</p>
                </div>
                <span class="w-fit rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wide {{ match ($run->status) { 'done' => 'bg-emerald-50 text-emerald-700', 'failed' => 'bg-rose-50 text-rose-700', 'running' => 'bg-indigo-50 text-indigo-700', default => 'bg-amber-50 text-amber-700' } }}">{{ $run->status }}</span>
            </a>
        @empty
            <p class="px-5 py-8 text-center text-sm text-slate-500">Belum ada run. Gunakan tombol Jalankan untuk membuat antrean pertama.</p>
        @endforelse
    </section>
@endsection
