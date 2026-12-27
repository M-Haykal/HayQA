@extends('layouts.app', ['title' => ($editing ? 'Edit' : 'Tambah') . ' project · QA Assistant'])

@section('content')
    <div class="mx-auto max-w-5xl">
        <a href="{{ route('projects.index') }}"
            class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900">
            <span aria-hidden="true">←</span> Kembali ke projects
        </a>

        <div class="mb-8 mt-5 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div
                    class="mb-3 inline-flex items-center gap-2 rounded-full border border-indigo-100 bg-indigo-50 px-3 py-1.5 text-xs font-bold uppercase tracking-[0.12em] text-indigo-700">
                    <span class="size-1.5 rounded-full bg-indigo-500"></span>
                    {{ $editing ? 'Pengaturan project' : 'Project baru' }}
                </div>
                <h1 class="text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl">
                    {{ $editing ? 'Perbarui project' : 'Mulai uji website' }}</h1>
                <p class="mt-2 max-w-2xl text-base leading-7 text-slate-600">Atur alamat website dan cara QA Assistant
                    menjelajahinya. Kamu bisa mengubah pengaturan ini kapan saja.</p>
            </div>
            @if ($editing)
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Project ID</p>
                    <p class="mt-1 font-mono text-sm font-semibold text-slate-700">#{{ $project->id }}</p>
                </div>
            @endif
        </div>

        <form x-data="{ loginMethod: @js(old('login_method', $project->login_config['method'] ?? 'form')) }" method="POST" action="{{ $editing ? route('projects.update', $project) : route('projects.store') }}"
            class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_290px] lg:items-start">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="space-y-6">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-6 flex items-start gap-4">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-lg font-bold text-indigo-700">
                            01</div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Informasi website</h2>
                            <p class="mt-1 text-sm text-slate-500">Tentukan website yang menjadi target pengujian.</p>
                        </div>
                    </div>

                    <div class="space-y-5">
                        <div>
                            <label for="name" class="block text-sm font-semibold text-slate-800">Nama project</label>
                            <p class="mt-1 text-xs text-slate-500">Nama singkat yang mudah dikenali di daftar project.</p>
                            <input id="name" name="name" required maxlength="255"
                                value="{{ old('name', $project->name) }}" placeholder="Contoh: Website toko online"
                                class="mt-2 block w-full rounded-xl border-slate-300 bg-white px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error('name') border-rose-400 @enderror"
                                @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            @error('name')
                                <p id="name-error" class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="base_url" class="block text-sm font-semibold text-slate-800">Base URL</label>
                            <p class="mt-1 text-xs text-slate-500">Crawler mulai dari alamat ini dan hanya mengikuti link
                                internal.</p>
                            <div class="relative mt-2">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400"
                                    aria-hidden="true">↗</span>
                                <input id="base_url" type="url" name="base_url" required maxlength="2048"
                                    value="{{ old('base_url', $project->base_url) }}" placeholder="https://website-anda.com"
                                    class="block w-full rounded-xl border-slate-300 bg-white py-3 pl-10 pr-3.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error('base_url') border-rose-400 @enderror"
                                    @error('base_url') aria-invalid="true" aria-describedby="base-url-error" @enderror>
                            </div>
                            @error('base_url')
                                <p id="base-url-error" class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-6 flex items-start gap-4">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-lg font-bold text-cyan-800">
                            02</div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Batas crawl</h2>
                            <p class="mt-1 text-sm text-slate-500">Batasi jangkauan dan frekuensi request saat pengujian.
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="max_pages" class="block text-sm font-semibold text-slate-800">Maks halaman</label>
                            <input id="max_pages" type="number" name="max_pages" min="1" max="500" required
                                value="{{ old('max_pages', $project->max_pages ?? 50) }}"
                                class="mt-2 block w-full rounded-xl border-slate-300 px-3 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('max_pages') border-rose-400 @enderror">
                            <p class="mt-1 text-xs text-slate-500">1 sampai 500 halaman</p>
                            @error('max_pages')
                                <p class="mt-1 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="max_depth" class="block text-sm font-semibold text-slate-800">Maks kedalaman</label>
                            <input id="max_depth" type="number" name="max_depth" min="0" max="20" required
                                value="{{ old('max_depth', $project->max_depth ?? 3) }}"
                                class="mt-2 block w-full rounded-xl border-slate-300 px-3 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('max_depth') border-rose-400 @enderror">
                            <p class="mt-1 text-xs text-slate-500">0 sampai 20 tingkat</p>
                            @error('max_depth')
                                <p class="mt-1 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="request_delay_ms" class="block text-sm font-semibold text-slate-800">Jeda
                                request</label>
                            <div class="relative mt-2">
                                <input id="request_delay_ms" type="number" name="request_delay_ms" min="250"
                                    max="60000" required
                                    value="{{ old('request_delay_ms', $project->request_delay_ms ?? 1000) }}"
                                    class="block w-full rounded-xl border-slate-300 py-3 pl-3 pr-12 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('request_delay_ms') border-rose-400 @enderror">
                                <span
                                    class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-xs font-medium text-slate-400">ms</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">250 sampai 60.000 ms</p>
                            @error('request_delay_ms')
                                <p class="mt-1 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <label for="respect_robots_txt"
                        class="mt-6 flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 transition hover:border-slate-300">
                        <input id="respect_robots_txt" type="checkbox" name="respect_robots_txt" value="1"
                            @checked(old('respect_robots_txt', $project->exists ? $project->respect_robots_txt : true))
                            class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span><span class="block text-sm font-semibold text-slate-800">Hormati aturan robots.txt</span><span
                                class="mt-1 block text-xs leading-5 text-slate-500">Crawler akan melewati path yang dilarang
                                dan mengikuti crawl delay yang dicantumkan website.</span></span>
                    </label>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-6 flex items-start gap-4">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-lg font-bold text-violet-700">
                            03</div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Login otomatis <span
                                    class="font-normal text-slate-400">· opsional</span></h2>
                            <p class="mt-1 text-sm text-slate-500">Isi jika halaman yang diuji hanya bisa dibuka setelah
                                login.</p>
                        </div>
                    </div>

                    <div class="space-y-5">
                        <div>
                            <label for="login_url" class="block text-sm font-semibold text-slate-800">URL halaman
                                login</label>
                            <input id="login_url" type="url" name="login_url"
                                value="{{ old('login_url', $project->login_config['url'] ?? '') }}"
                                placeholder="https://website-anda.com/login"
                                class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error('login_url') border-rose-400 @enderror">
                            @error('login_url')
                                <p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="login_role" class="block text-sm font-semibold text-slate-800">Nama role
                                sesi</label>
                            <input id="login_role" name="login_role"
                                value="{{ old('login_role', $project->login_config['role'] ?? 'default') }}"
                                placeholder="default"
                                class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error('login_role') border-rose-400 @enderror">
                            <p class="mt-1 text-xs text-slate-500">Nama ini membedakan sesi Playwright per project dan
                                role.</p>
                            @error('login_role')
                                <p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="login_method" class="block text-sm font-semibold text-slate-800">Metode login</label>
                            <select id="login_method" name="login_method" x-model="loginMethod" class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="form">Form username dan password</option>
                                <option value="google">Lanjutkan dengan Google</option>
                            </select>
                            <p class="mt-1.5 text-xs leading-5 text-slate-500">Mode Google mengisi akun Google melalui langkah OAuth di browser. Email atau nomor telepon dapat dipakai sebagai identitas akun.</p>
                        </div>

                        <div x-cloak x-show="loginMethod === 'form'" class="space-y-5">
                            <div class="grid gap-4 sm:grid-cols-2">
                                @foreach ([
                'username_selector' => ['Selector username', '#email'],
                'password_selector' => ['Selector password', '#password'],
                'submit_selector' => ['Selector tombol submit', 'button[type=submit]'],
            ] as $field => [$label, $placeholder])
                                    <div>
                                        <label for="{{ $field }}" class="block text-sm font-semibold text-slate-800">{{ $label }}</label>
                                        <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $project->login_config[$field] ?? '') }}" placeholder="{{ $placeholder }}" :disabled="loginMethod !== 'form'" class="mt-2 block w-full rounded-xl border-slate-300 px-3 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error($field) border-rose-400 @enderror">
                                        @error($field)<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="login_username" class="block text-sm font-semibold text-slate-800">Username login</label>
                                    <input id="login_username" name="login_username" value="{{ old('login_username', $project->login_config['username'] ?? '') }}" autocomplete="off" :disabled="loginMethod !== 'form'" class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @error('login_username')<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="login_password" class="block text-sm font-semibold text-slate-800">Password login</label>
                                    <input id="login_password" type="password" name="login_password" autocomplete="new-password" :disabled="loginMethod !== 'form'" placeholder="{{ $editing && $project->login_config ? 'Kosongkan untuk mempertahankan password' : 'Masukkan password' }}" class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500">
                                    @error('login_password')<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>

                        <div x-cloak x-show="loginMethod === 'google'" class="space-y-5 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
                            <p class="text-sm leading-6 text-indigo-950">Isi selector dari halaman login website dan halaman Google yang muncul setelah tombol Google ditekan. Kredensial Google disimpan dalam konfigurasi terenkripsi project.</p>
                            <div class="grid gap-4 sm:grid-cols-2">
                                @foreach ([
                    'google_button_selector' => ['Tombol Google di website', 'a[href*="google"], button', 'a[href*="google"], button'],
                    'google_identifier_selector' => ['Kolom email / telepon Google', 'input[type="email"], input[type="text"], #identifierId', 'input[type="email"], input[type="text"], #identifierId'],
                    'google_identifier_next_selector' => ['Tombol lanjut identitas', '#identifierNext', '#identifierNext'],
                    'google_password_selector' => ['Kolom password Google', 'input[type="password"]', 'input[type="password"]'],
                    'google_password_next_selector' => ['Tombol lanjut password', '#passwordNext', '#passwordNext'],
                ] as $field => [$label, $placeholder, $defaultValue])
                                    <div>
                                        <label for="{{ $field }}" class="block text-sm font-semibold text-slate-800">{{ $label }}</label>
                                        <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $project->login_config[$field] ?? $defaultValue) }}" placeholder="{{ $placeholder }}" :disabled="loginMethod !== 'google'" class="mt-2 block w-full rounded-xl border-slate-300 px-3 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error($field) border-rose-400 @enderror">
                                        @error($field)<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="google_identifier" class="block text-sm font-semibold text-slate-800">Email atau nomor telepon Google</label>
                                    <input id="google_identifier" name="google_identifier" value="{{ old('google_identifier', $project->login_config['google_identifier'] ?? '') }}" autocomplete="username" :disabled="loginMethod !== 'google'" class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('google_identifier') border-rose-400 @enderror">
                                    @error('google_identifier')<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="google_password" class="block text-sm font-semibold text-slate-800">Password Google</label>
                                    <input id="google_password" type="password" name="google_password" autocomplete="new-password" :disabled="loginMethod !== 'google'" placeholder="{{ $editing && ($project->login_config['method'] ?? '') === 'google' ? 'Kosongkan untuk mempertahankan password' : 'Masukkan password' }}" class="mt-2 block w-full rounded-xl border-slate-300 px-3.5 py-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-indigo-500 @error('google_password') border-rose-400 @enderror">
                                    @error('google_password')<p class="mt-1.5 text-sm font-medium text-rose-700">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            <p class="text-xs leading-5 text-slate-600">CAPTCHA dan verifikasi dua langkah tidak dapat diotomasi. Google dapat membatasi login otomatis jika mendeteksi aktivitas tidak biasa.</p>
                        </div>
                    </div>

                    <div class="mt-5 flex gap-3 rounded-xl border border-emerald-100 bg-emerald-50 p-4 text-emerald-950">
                        <span class="mt-0.5 text-emerald-700" aria-hidden="true">●</span>
                        <p class="text-xs leading-5">Kredensial dienkripsi sebelum disimpan. Kredensial tidak
                            ditampilkan di laporan.</p>
                    </div>
                </section>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('projects.index') }}"
                        class="inline-flex justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">Batal</a>
                    <button type="submit"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-sm shadow-indigo-200 transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        {{ $editing ? 'Simpan perubahan' : 'Buat project' }} <span aria-hidden="true">→</span>
                    </button>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-6">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="bg-slate-950 px-5 py-5 text-white">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-cyan-300">Konfigurasi run</p>
                        <h2 class="mt-2 text-lg font-bold">Kontrol tetap di tanganmu</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-300">Run dimulai manual dari dashboard. Crawl berhenti
                            sesuai batas halaman dan kedalaman yang kamu pilih.</p>
                    </div>
                    <div class="space-y-4 p-5">
                        <label for="ai_issue_enrichment" class="flex cursor-pointer items-start gap-3">
                            <input id="ai_issue_enrichment" type="checkbox" name="ai_issue_enrichment" value="1"
                                @checked(old('ai_issue_enrichment', $project->exists ? $project->ai_issue_enrichment : true))
                                class="mt-0.5 size-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500">
                            <span><span class="flex items-center gap-2 text-sm font-bold text-slate-900">Saran issue dengan
                                    Gemini <span
                                        class="rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-bold uppercase text-violet-700">AI</span></span><span
                                    class="mt-1 block text-xs leading-5 text-slate-500">Buat penjelasan dan saran lebih
                                    spesifik. Maksimal 20 issue unik per run; hasil yang sama memakai cache.</span></span>
                        </label>
                        <div class="border-t border-slate-100 pt-4">
                            <div class="flex items-center justify-between text-xs"><span
                                    class="font-medium text-slate-500">Crawl awal</span><span
                                    class="font-semibold text-slate-800">Base URL</span></div>
                            <div class="mt-2 flex items-center justify-between text-xs"><span
                                    class="font-medium text-slate-500">Screenshot</span><span
                                    class="font-semibold text-slate-800">Setiap halaman</span></div>
                            <div class="mt-2 flex items-center justify-between text-xs"><span
                                    class="font-medium text-slate-500">Jadwal otomatis</span><span
                                    class="font-semibold text-slate-400">Belum tersedia</span></div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-indigo-100 bg-indigo-50/70 p-5">
                    <div class="flex size-9 items-center justify-center rounded-xl bg-white text-indigo-700 shadow-sm"
                        aria-hidden="true">✦</div>
                    <h2 class="mt-3 text-sm font-bold text-slate-900">Tips setup</h2>
                    <ul class="mt-2 space-y-2 text-xs leading-5 text-slate-600">
                        <li class="flex gap-2"><span class="font-bold text-indigo-500">01</span> Mulai dengan batas kecil
                            untuk memastikan konfigurasi tepat.</li>
                        <li class="flex gap-2"><span class="font-bold text-indigo-500">02</span> Gunakan akun QA khusus
                            untuk login otomatis.</li>
                        <li class="flex gap-2"><span class="font-bold text-indigo-500">03</span> Jeda request membantu
                            mengurangi beban website target.</li>
                    </ul>
                </section>
            </aside>
        </form>
    </div>
@endsection
