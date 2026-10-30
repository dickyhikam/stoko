{{-- Halaman legal (syarat & privasi). Isi di resources/views/legal/{terms,privacy}.blade.php;
     tiap <section id="..."> dengan <h2> otomatis jadi item daftar isi. --}}
@php
    $isTerms = $content === 'legal.terms';
    $email = config('mail.from.address');
    $intro = $isTerms
        ? 'Aturan main memakai Tosellba, ditulis dengan bahasa sehari-hari. Termasuk janji kami menjaga resep dan takaran usaha Anda tetap rahasia.'
        : 'Data apa yang kami proses, untuk apa, siapa yang bisa melihatnya, dan bagaimana kami menjaganya sesuai UU Pelindungan Data Pribadi.';
    $summary = $isTerms ? [
        ['lock', 'Resep tetap rahasia', 'Resep, takaran, dan HPP milik Anda. Tidak dibagikan, dijual, atau dipakai melatih AI.'],
        ['users', 'Anda atur aksesnya', 'Kasir tidak bisa membuka halaman bahan & resep. Hanya pemilik dan admin.'],
        ['card', 'Tanpa perpanjangan otomatis', 'Bayar per 30 hari. Berhenti kapan saja tanpa denda.'],
        ['undo', 'Bisa minta dihapus', 'Minta salinan atau hapus semua data usaha kapan pun.'],
    ] : [
        ['ban', 'Tidak menjual data', 'Data transaksi dan resep tidak dipakai untuk iklan atau melatih AI.'],
        ['lock', 'Terpisah per usaha', 'Data usaha Anda tidak bisa dibuka usaha lain. Panel tim kami tidak menampilkan isi resep.'],
        ['bell', 'Diberi tahu bila ada insiden', 'Paling lambat 3 × 24 jam sejak kami mengetahuinya.'],
        ['shield-x', 'Hak Anda sesuai UU PDP', 'Minta salinan, perbaikan, atau penghapusan data kapan saja.'],
    ];
@endphp
<x-layouts.guest :title="$title.' · Tosellba'">
    @push('head')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <style>
            .legal-dots { background-image: radial-gradient(rgba(255,255,255,.09) 1px, transparent 1px); background-size: 22px 22px; }
            @keyframes legalRise { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
            .legal-rise { animation: legalRise .8s cubic-bezier(.22,1,.36,1) backwards; animation-delay: var(--d, 0s); }

            /* Isi dokumen */
            .legal section { scroll-margin-top: 24px; padding-top: 2rem; margin-top: 2rem; border-top: 1px solid rgba(12,38,41,.07); }
            .legal section:first-child { padding-top: 0; margin-top: 0; border-top: 0; }
            .legal h2 { font-size: 20px; line-height: 1.3; font-weight: 800; letter-spacing: -.01em; color: #0c2629; }
            .legal h3 { margin-top: 1.25rem; font-size: 15px; font-weight: 700; color: #0c2629; }
            .legal p { margin-top: .6rem; }
            .legal h3 + p { margin-top: .25rem; }
            .legal ul { margin-top: .75rem; display: grid; gap: .55rem; }
            .legal li { position: relative; padding-left: 1.4rem; }
            .legal li::before { content: ''; position: absolute; left: .2rem; top: .62em; width: 7px; height: 7px; border-radius: 9999px; background: #cdf065; box-shadow: 0 0 0 2px #0c2629 inset; }
            .legal b { color: #0c2629; font-weight: 700; }
            .legal a { color: #0c2629; text-decoration: underline; text-underline-offset: 3px; text-decoration-color: rgba(12,38,41,.3); }
            .legal a:hover { text-decoration-color: #0c2629; }
            .legal .callout { margin-top: 1rem; display: flex; gap: .85rem; border-radius: 20px; padding: 1rem 1.15rem; background: #f1fad3; border: 1px solid #cdf065; color: #123236; font-weight: 600; }
            .legal .callout svg { flex: none; margin-top: .15rem; }

            @media (prefers-reduced-motion: reduce) { .legal-rise { animation: none; } }
            @media print {
                .no-print { display: none !important; }
                .print-plain { background: #fff !important; color: #0c2629 !important; padding-bottom: 1rem !important; }
                .print-plain * { color: #0c2629 !important; }
                .legal-card { box-shadow: none !important; border: 0 !important; padding: 0 !important; }
                .legal section { break-inside: avoid-page; }
            }
        </style>
    @endpush

    <div class="min-h-screen bg-canvas font-display text-forest-900" x-data="legalPage()">
        {{-- Progres baca --}}
        <div class="no-print fixed top-0 inset-x-0 z-50 h-[3px] bg-zest origin-left" :style="`transform: scaleX(${progress})`" style="transform: scaleX(0)"></div>

        <header class="print-plain relative overflow-hidden bg-forest-900 text-white px-5 pt-6 pb-28 md:pb-32">
            <div aria-hidden="true" class="no-print absolute inset-0 legal-dots"></div>
            <div aria-hidden="true" class="no-print absolute -top-40 -right-24 w-[30rem] h-[30rem] rounded-full bg-zest/10 blur-3xl"></div>
            <div aria-hidden="true" class="no-print absolute -bottom-40 -left-24 w-[26rem] h-[26rem] rounded-full bg-forest-600/40 blur-3xl"></div>

            <div class="relative max-w-6xl mx-auto">
                <div class="flex items-center justify-between gap-4">
                    <a href="{{ route('welcome') }}" class="group flex items-center gap-2.5" aria-label="Tosellba">
                        <span class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center shadow-lg shadow-zest/20 transition-transform duration-300 group-hover:rotate-[-8deg]">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
                        </span>
                        <span class="font-extrabold text-[21px] tracking-[-0.03em]">Tosellba<span class="text-zest">.</span></span>
                    </a>
                    <a href="{{ route('welcome') }}" class="no-print text-[13px] font-semibold text-white/60 hover:text-white transition">← Kembali ke beranda</a>
                </div>

                <div class="mt-12 md:mt-16 max-w-3xl">
                    <nav class="no-print legal-rise inline-flex p-1 rounded-full bg-white/[0.06] border border-white/10 text-[13px] font-semibold" aria-label="Dokumen legal">
                        <a href="{{ route('legal.terms') }}" @if($isTerms) aria-current="page" @endif
                           class="h-9 px-4 rounded-full inline-flex items-center transition {{ $isTerms ? 'bg-zest text-forest-900' : 'text-white/60 hover:text-white' }}">Syarat & Ketentuan</a>
                        <a href="{{ route('legal.privacy') }}" @unless($isTerms) aria-current="page" @endunless
                           class="h-9 px-4 rounded-full inline-flex items-center transition {{ $isTerms ? 'text-white/60 hover:text-white' : 'bg-zest text-forest-900' }}">Kebijakan Privasi</a>
                    </nav>
                    <h1 class="legal-rise mt-6 text-[36px] md:text-[54px] font-extrabold leading-[1.05] tracking-[-0.03em]" style="--d: .08s">{{ $title }}</h1>
                    <p class="legal-rise mt-4 max-w-xl text-white/60 leading-relaxed" style="--d: .16s">{{ $intro }}</p>
                    <div class="legal-rise mt-6 flex flex-wrap items-center gap-2 text-[12px] font-semibold" style="--d: .24s">
                        <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/[0.06] border border-white/10 text-white/70">
                            <x-icon name="calendar" class="w-3.5 h-3.5 text-zest" /> Berlaku sejak {{ $since }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/[0.06] border border-white/10 text-white/70">
                            <x-icon name="clock" class="w-3.5 h-3.5 text-zest" /> <span>± <span x-text="minutes">5</span> menit baca</span>
                        </span>
                        <button type="button" onclick="window.print()" class="no-print inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/[0.06] border border-white/10 text-white/70 hover:text-white hover:bg-white/10 transition">
                            <x-icon name="receipt" class="w-3.5 h-3.5 text-zest" /> Cetak / simpan PDF
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <div class="relative px-5 -mt-20 md:-mt-24 pb-16">
            <div class="max-w-6xl mx-auto">
                {{-- Ringkasan --}}
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach($summary as $i => [$icon, $head, $text])
                        <div class="legal-rise flex sm:block gap-3.5 rounded-[24px] bg-white border border-forest-900/5 shadow-xl shadow-forest-900/[0.06] p-4 sm:p-5" style="--d: {{ .3 + $i * .07 }}s">
                            <span class="w-10 h-10 shrink-0 rounded-2xl {{ $i === 0 ? 'bg-zest text-forest-900' : 'bg-canvas text-forest-800' }} flex items-center justify-center"><x-icon :name="$icon" class="w-5 h-5" /></span>
                            <div>
                                <div class="sm:mt-3.5 font-bold text-[15px]">{{ $head }}</div>
                                <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">{{ $text }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-8 grid lg:grid-cols-[250px_1fr] gap-8 items-start">
                    {{-- Daftar isi (dibangun dari section di isi dokumen) --}}
                    <aside class="no-print lg:sticky lg:top-6">
                        <details class="lg:hidden group rounded-[20px] bg-white border border-forest-900/5 px-5 py-4">
                            <summary class="flex items-center justify-between cursor-pointer list-none text-[14px] font-bold">
                                Daftar isi <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-open:rotate-180" />
                            </summary>
                            <ol class="mt-3 space-y-1 text-[14px]">
                                <template x-for="t in toc" :key="t.id">
                                    <li><a :href="`#${t.id}`" class="block py-1.5 text-forest-900/65 hover:text-forest-900" x-text="t.label"></a></li>
                                </template>
                            </ol>
                        </details>
                        <nav class="hidden lg:block" aria-label="Daftar isi">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-forest-900/40 px-3">Daftar isi</div>
                            <ol class="mt-3 space-y-0.5 text-[13px]">
                                <template x-for="t in toc" :key="t.id">
                                    <li>
                                        <a :href="`#${t.id}`" class="relative flex items-center gap-2 rounded-xl px-3 py-2 transition"
                                           :class="active === t.id ? 'bg-white text-forest-900 font-semibold shadow-sm' : 'text-forest-900/55 hover:text-forest-900'">
                                            <span class="w-1.5 h-1.5 shrink-0 rounded-full transition" :class="active === t.id ? 'bg-zest ring-2 ring-forest-900' : 'bg-forest-900/15'"></span>
                                            <span x-text="t.label"></span>
                                        </a>
                                    </li>
                                </template>
                            </ol>
                        </nav>
                    </aside>

                    <article x-ref="article" class="legal-card legal rounded-[28px] bg-white border border-forest-900/5 p-6 md:p-10 text-[15px] leading-relaxed text-forest-900/75">
                        @include($content)
                    </article>
                </div>

                {{-- Kontak --}}
                <div class="no-print mt-8 lg:ml-[282px] relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-6 md:p-8 flex flex-col md:flex-row md:items-center gap-5">
                    <div aria-hidden="true" class="absolute -top-20 -right-10 w-64 h-64 rounded-full bg-zest/15 blur-3xl"></div>
                    <span class="relative w-12 h-12 shrink-0 rounded-2xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="mail" class="w-5 h-5" /></span>
                    <div class="relative flex-1">
                        <div class="font-bold text-[17px]">Ada pertanyaan soal data atau resep Anda?</div>
                        <p class="mt-1 text-[14px] text-white/60">Tulis ke kami. Permintaan salinan atau penghapusan data kami tanggapi paling lambat 3 × 24 jam hari kerja.</p>
                    </div>
                    <div class="relative flex flex-wrap gap-2">
                        <a href="mailto:{{ $email }}" class="tap h-11 px-5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold transition">{{ $email }}</a>
                        <a href="{{ $isTerms ? route('legal.privacy') : route('legal.terms') }}" class="tap h-11 px-5 rounded-full border border-white/15 hover:bg-white/10 text-sm font-semibold transition">{{ $isTerms ? 'Kebijakan Privasi' : 'Syarat & Ketentuan' }}</a>
                    </div>
                </div>
                <p class="mt-8 text-center text-[12px] text-forest-900/45">© {{ date('Y') }} Tosellba. Dibuat di Indonesia.</p>
            </div>
        </div>
    </div>

    <script>
        function legalPage() {
            return {
                toc: [], active: '', progress: 0, minutes: 5,
                init() {
                    const article = this.$refs.article;
                    const sections = [...article.querySelectorAll('section[id]')];
                    this.toc = sections.map(s => ({ id: s.id, label: (s.querySelector('h2')?.textContent || '').replace(/^\d+\.\s*/, '').trim() }));
                    this.active = sections[0]?.id ?? '';
                    this.minutes = Math.max(1, Math.round(article.innerText.split(/\s+/).length / 200));
                    if ('IntersectionObserver' in window) {
                        const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) this.active = e.target.id; }), { rootMargin: '-15% 0px -75% 0px' });
                        sections.forEach(s => io.observe(s));
                    }
                    const onScroll = () => {
                        const r = article.getBoundingClientRect();
                        this.progress = Math.min(1, Math.max(0, (innerHeight * .4 - r.top) / r.height));
                    };
                    addEventListener('scroll', onScroll, { passive: true });
                    onScroll();
                },
            };
        }
    </script>
</x-layouts.guest>
