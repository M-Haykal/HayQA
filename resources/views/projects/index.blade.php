@extends('layouts.app', ['title' => 'Projects · QA Assistant'])

@section('content')
    <div class="mb-6 flex items-end justify-between">
        <div><p class="text-sm font-semibold uppercase tracking-wider text-indigo-600">Dashboard</p><h1 class="mt-1 text-3xl font-bold">Projects</h1><p class="mt-2 text-slate-600">Kelola website yang akan diperiksa.</p></div>
    </div>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        @forelse ($projects as $project)
            <div class="flex flex-col gap-4 border-b border-slate-100 p-5 last:border-0 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <a href="{{ route('projects.show', $project) }}" class="text-lg font-semibold text-slate-900 hover:text-indigo-700">{{ $project->name }}</a>
                    <p class="mt-1 truncate text-sm text-slate-500">{{ $project->base_url }}</p>
                    <p class="mt-2 text-xs text-slate-500">{{ $project->test_runs_count }} run · maks {{ $project->max_pages }} halaman · kedalaman {{ $project->max_depth }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('projects.edit', $project) }}" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium hover:bg-slate-50">Edit</a>
                    <form method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('Hapus project ini beserta riwayat run-nya?')">
                        @csrf @method('DELETE')
                        <button class="rounded-md border border-rose-200 px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="p-10 text-center"><h2 class="font-semibold">Belum ada project</h2><p class="mt-1 text-sm text-slate-500">Tambahkan website pertama untuk memulai.</p><a href="{{ route('projects.create') }}" class="mt-4 inline-block rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Tambah project</a></div>
        @endforelse
    </div>
@endsection
