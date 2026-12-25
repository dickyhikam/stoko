{{-- Sidebar gelap: cari menu (⌘K), menu bertingkat, pusat & cabang, kartu paket. Drawer di HP, menempel di desktop. Variabel dari layouts.app --}}
<div x-show="drawer" x-cloak x-transition.opacity @click="drawer = false" class="lg:hidden fixed inset-0 z-40 bg-forest-950/50"></div>

{{-- Tertutup secara bawaan (juga sebelum Alpine siap); `!translate-x-0` membukanya --}}
<aside class="fixed inset-y-0 left-0 z-50 w-[272px] max-w-[86vw] p-3 -translate-x-full transition-transform duration-300 ease-out-soft
              lg:static lg:z-auto lg:w-[248px] lg:max-w-none lg:p-0 lg:translate-x-0 lg:shrink-0"
       :class="{ '!translate-x-0': drawer, 'lg:hidden': collapsed }"
       x-data="{ q: '', match(label) { return this.q === '' || label.toLowerCase().includes(this.q.toLowerCase()) } }"
       @keydown.window.meta.k.prevent="$refs.search.focus()" @keydown.window.ctrl.k.prevent="$refs.search.focus()">
    {{-- Desktop: latar gelap dari bidang di layout (sidebar transparan); HP: drawer punya latar sendiri --}}
    <div class="h-full lg:sticky lg:top-5 lg:h-[calc(100vh-2.5rem)] flex flex-col rounded-2xl bg-forest-950 text-white overflow-hidden relative ring-1 ring-white/5
                lg:rounded-none lg:bg-transparent lg:ring-0 lg:overflow-visible">

        {{-- Kepala --}}
        <div class="relative px-3 pt-2.5 flex items-center gap-2.5">
            <button type="button" @click="window.innerWidth >= 1024 ? toggle() : (drawer = false)"
                    class="w-8 h-8 shrink-0 rounded-full border border-white/15 hover:bg-white/10 flex items-center justify-center text-white/80" aria-label="Tutup menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5"><path d="m11 17-5-5 5-5M18 17l-5-5 5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div class="min-w-0 flex-1">
                <div class="font-semibold text-[16px] tracking-[-0.01em] leading-tight truncate">{{ $activeGroup['title'] ?? 'Menu' }}</div>
                <div class="text-[10px] text-white/40 truncate">{{ $tenant?->name }} · {{ $tenant?->isBranch() ? 'Cabang' : 'Pusat' }}</div>
            </div>
            @if($isOwner)
                <a href="{{ route('more.settings') }}" wire:navigate title="Pengaturan {{ strtolower(\App\Support\BusinessType::term('store')) }}"
                   class="w-8 h-8 shrink-0 rounded-lg border border-white/15 hover:bg-white/10 flex items-center justify-center text-white/70 hover:text-white">
                    <x-icon name="settings" class="w-4 h-4" />
                </a>
            @endif
        </div>

        {{-- Cari menu --}}
        <div class="relative mt-2.5 px-3 border-b border-white/10">
            <div class="relative h-11 flex items-center">
                <x-icon name="search" class="w-4 h-4 text-white/70 absolute left-1 pointer-events-none" stroke="1.9" />
                <input x-ref="search" x-model="q" @keydown.escape="q = ''; $el.blur()" type="search" placeholder="Cari menu" aria-label="Cari menu"
                       class="w-full h-full pl-8 pr-12 bg-transparent border-0 text-[13px] text-white placeholder:text-white/70 focus:ring-0">
                <kbd class="hidden lg:flex absolute right-0 h-6 px-2 rounded-lg bg-white/10 border border-white/10 text-[11px] font-semibold text-white/75 items-center gap-1">⌘ K</kbd>
            </div>
        </div>

        <div class="relative flex-1 overflow-y-auto px-2.5 pt-3 pb-3 [scrollbar-width:thin] [scrollbar-color:rgba(255,255,255,.15)_transparent]">
            {{-- Menu bertingkat --}}
            <ul class="space-y-1">
                @foreach($groups as $g)
                    @php
                        $isActiveGroup = $activeGroup && $activeGroup['key'] === $g['key'];
                        $labels = collect($g['items'])->pluck('label')->push($g['title'])->implode(' ');
                        $pill = $isActiveGroup ? 'bg-zest text-forest-900 shadow-lg shadow-zest/20' : 'text-white/70 hover:text-white hover:bg-white/5';
                    @endphp
                    {{-- data-tour: sasaran tur Beranda (partials/guide/home-tour) --}}
                    <li x-data="{ open: {{ $isActiveGroup ? 'true' : 'false' }} }" x-show="match(@js($labels))" x-effect="if (q !== '') open = true"
                        data-tour="{{ ['sales' => 'nav-sell', 'catalog' => 'nav-products', 'reports' => 'nav-reports', 'guide' => 'nav-guide'][$g['key']] ?? '' }}">
                        @if($g['route'])
                            <a href="{{ route($g['route']) }}" wire:navigate @click="drawer = false"
                               class="flex items-center gap-2.5 h-10 px-3 rounded-xl text-[13px] font-semibold transition {{ $pill }}">
                                <x-icon :name="$g['icon']" class="w-[18px] h-[18px]" />
                                <span class="flex-1">{{ $g['title'] }}</span>
                            </a>
                        @else
                            <button type="button" @click="open = ! open" :aria-expanded="open"
                                    class="w-full flex items-center gap-2.5 h-10 px-3 rounded-xl text-[13px] font-semibold transition {{ $pill }}">
                                <x-icon :name="$g['icon']" class="w-[18px] h-[18px]" />
                                <span class="flex-1 text-left">{{ $g['title'] }}</span>
                                {{-- Grup terlipat: pesanan baru dari meja tetap terlihat --}}
                                @if(collect($g['items'])->contains(fn ($it) => ! ($it['locked'] ?? false) && ($live[$it['route']] ?? null) === 'waiting'))
                                    <span data-live="waiting" x-show="! open" @if($isActiveGroup) x-cloak @endif title="Pesanan baru dari meja" class="empty:hidden h-5 min-w-5 px-1.5 rounded-md bg-amber-400 text-forest-900 text-[10px] font-bold flex items-center justify-center">{{ $pulse['waiting'] ?: '' }}</span>
                                @endif
                                <span class="transition-transform" :class="open ? 'rotate-180' : ''"><x-icon name="chevron-down" class="w-4 h-4" /></span>
                            </button>
                            <ul x-show="open" x-collapse class="relative ml-5 mt-1 mb-1 space-y-0.5">
                                <span class="absolute left-0 top-0 bottom-5 w-px bg-white/15"></span>
                                @foreach($g['items'] as $it)
                                    @php $on = \App\Support\AppNav::isActive($it); @endphp
                                    <li class="relative pl-4" x-show="match(@js($it['label'].' '.$g['title']))">
                                        <span class="absolute left-0 top-0 h-1/2 w-4 border-b border-l border-white/15 rounded-bl-xl"></span>
                                        <a href="{{ route($it['route']) }}" wire:navigate @click="drawer = false"
                                           class="flex items-center gap-2 h-8 px-2.5 rounded-lg text-[12.5px] transition
                                                  {{ $on ? 'bg-white/10 text-white font-semibold ring-1 ring-white/10' : 'text-white/55 hover:text-white hover:bg-white/5' }}">
                                            <span class="flex-1 truncate">{{ $it['label'] }}</span>
                                            @if($it['locked'] ?? false)
                                                <span title="Ada di {{ \App\Support\PlanLimits::label() }}" class="w-5 h-5 rounded-md bg-zest/15 text-zest flex items-center justify-center"><x-icon name="lock" class="w-3 h-3" stroke="2.4" /></span>
                                            @elseif($key = $live[$it['route']] ?? null)
                                                <span data-live="{{ $key }}" class="peer empty:hidden h-5 min-w-5 px-1.5 rounded-md text-[10px] font-semibold flex items-center justify-center {{ $on ? 'bg-zest text-forest-900' : 'bg-white/10 text-white/70' }}">{{ $pulse[$key] ?: '' }}</span>
                                                <x-icon name="chevron-right" class="hidden peer-empty:block w-4 h-4 {{ $on ? 'text-zest' : 'text-white/25' }}" />
                                            @elseif($it['badge'] !== null)
                                                <span class="h-5 min-w-5 px-1.5 rounded-md text-[10px] font-semibold flex items-center justify-center {{ $on ? 'bg-zest text-forest-900' : 'bg-white/10 text-white/70' }}">{{ $it['badge'] }}</span>
                                            @else
                                                <x-icon name="chevron-right" class="w-4 h-4 {{ $on ? 'text-zest' : 'text-white/25' }}" />
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Pusat & cabang di grup usaha ini --}}
            @if($groupSize > 1 || $canAddOutlet)
                <div x-show="q === ''">
                    <div class="mt-5 mb-1.5 px-1 flex items-center justify-between">
                        <span class="text-[12px] font-semibold text-white/70">Pusat & cabang</span>
                        @if($isOwner && $groupSize > 1)
                            <a href="{{ route('reports.branches') }}" wire:navigate title="Laporan semua cabang" class="text-white/45 hover:text-white"><x-icon name="chart" class="w-4 h-4" /></a>
                        @endif
                    </div>
                    @if($root)
                        <div class="flex items-center gap-2.5 h-9 px-2.5 rounded-xl {{ $root->id === $tenant?->id ? 'bg-white/10 text-white' : 'text-white/65' }}">
                            <x-icon name="store" class="w-[18px] h-[18px] {{ $root->id === $tenant?->id ? 'text-zest' : '' }}" />
                            <span class="flex-1 truncate text-[13px] font-medium">{{ $root->name }}</span>
                            <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-white/10 text-white/60">Pusat</span>
                        </div>
                        @if($branches->isNotEmpty())
                            <ul class="relative ml-5 mt-1 space-y-1">
                                <span class="absolute left-0 top-0 bottom-5 w-px bg-white/15"></span>
                                @foreach($branches as $b)
                                    @php $here = $b->id === $tenant?->id; @endphp
                                    <li class="relative pl-5">
                                        <span class="absolute left-0 top-0 h-1/2 w-4 border-b border-l border-white/15 rounded-bl-xl"></span>
                                        <div class="flex items-center gap-2 h-8 px-2.5 rounded-lg text-[12.5px] {{ $here ? 'bg-white/10 text-white font-semibold' : 'text-white/55' }}">
                                            <x-icon name="stores" class="w-4 h-4 {{ $here ? 'text-zest' : '' }}" />
                                            <span class="flex-1 truncate">{{ $b->name }}</span>
                                            @if($here)<span class="text-[10px] font-semibold text-zest">Aktif</span>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif

                    @if($canAddOutlet)
                        <a href="{{ route('outlets.create') }}" wire:navigate @click="drawer = false"
                           class="mt-2.5 h-10 rounded-xl border border-dashed border-white/25 hover:border-white/45 hover:bg-white/5 text-white/75 hover:text-white text-[13px] font-medium flex items-center justify-center gap-2 transition">
                            <span class="w-6 h-6 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-3.5 h-3.5" stroke="3" /></span>
                            Tambah cabang
                        </a>
                    @endif
                </div>
            @endif

            {{-- HP: rail tidak tampil, jadi pindah toko & tambah usaha dari sini --}}
            @if($tenantCount > 1 || $canAddOutlet)
                <div class="lg:hidden mt-6" x-show="q === ''">
                    @if($tenantCount > 1)
                        <div class="px-1 mb-2 text-[12px] font-semibold text-white/70">Pindah toko</div>
                        <livewire:layout.tenant-switcher variant="sidebar" />
                    @endif
                    @if($canAddOutlet)
                        <a href="{{ route('businesses.create') }}" wire:navigate @click="drawer = false"
                           class="mt-2.5 h-10 rounded-xl bg-white/5 hover:bg-white/10 text-white/75 hover:text-white text-[13px] font-medium flex items-center justify-center gap-2 transition">
                            <x-icon name="store" class="w-4 h-4" /> Tambah usaha baru
                        </a>
                    @endif
                </div>
            @endif
        </div>

        {{-- Kartu paket --}}
        <div class="relative p-2.5 pt-1.5">
            <div class="relative rounded-xl bg-white/[0.06] border border-white/10 p-3.5">
                <div class="relative flex items-start justify-between">
                    <span class="text-[11px] font-medium text-white/55">Paket Anda</span>
                    <span class="text-[11px] font-semibold px-2 py-1 rounded-lg bg-white/10 text-white/80">{{ $plan['name'] ?? '—' }}</span>
                </div>
                @if($trialDays !== null)
                    <div class="relative mt-2.5 text-[14px] font-bold">{{ $trialDays > 0 ? 'Trial segera berakhir' : 'Trial berakhir hari ini' }}</div>
                    <div class="relative mt-0.5 text-[11px] text-white/60">Trial berakhir {{ $trialDays }} hari lagi.{{ $isOwner ? ' Naikkan paket supaya tetap jalan.' : ' Hubungi owner untuk perpanjang.' }}</div>
                    <div class="relative mt-3 h-1.5 rounded-full bg-white/10 overflow-hidden">
                        <div class="h-full rounded-full {{ $trialDays <= 3 ? 'bg-amber-300' : 'bg-zest' }}" style="width: {{ $trialPct }}%"></div>
                    </div>
                    @if($isOwner)
                        <a href="{{ route('more.plan') }}" wire:navigate @click="drawer = false"
                           class="relative mt-2.5 h-9 rounded-xl bg-white/10 hover:bg-zest hover:text-forest-900 border border-white/10 text-[13px] font-semibold flex items-center justify-center gap-1.5 transition">
                            Naikkan paket
                        </a>
                    @endif
                @elseif($tenant?->isFree())
                    <div class="relative mt-2.5 text-[14px] font-bold">{{ \App\Support\PlanLimits::label('gratis') }}</div>
                    <div class="relative mt-0.5 text-[11px] text-white/60">1 pengguna · {{ $productLimit ?? '∞' }} {{ mb_strtolower(\App\Support\BusinessType::term('product')) }} · ada iklan</div>
                    @if($isOwner)
                        <a href="{{ route('more.plan') }}" wire:navigate @click="drawer = false"
                           class="relative mt-2.5 h-9 rounded-xl bg-zest text-forest-900 text-[13px] font-semibold flex items-center justify-center gap-1.5 transition hover:brightness-95">
                            Buka semua fitur
                        </a>
                    @endif
                @elseif($renewSoon)
                    <div class="relative mt-2.5 text-[14px] font-bold">{{ $subDays > 0 ? 'Paket berakhir '.$subDays.' hari lagi' : 'Paket berakhir hari ini' }}</div>
                    <div class="relative mt-0.5 text-[11px] text-white/60">Sampai {{ $tenant->subscription_ends_at->translatedFormat('j M Y') }}.{{ $isOwner ? ' Perpanjang supaya tetap jalan.' : ' Hubungi owner untuk perpanjang.' }}</div>
                    <div class="relative mt-3 h-1.5 rounded-full bg-white/10 overflow-hidden">
                        <div class="h-full rounded-full {{ $subDays <= 3 ? 'bg-amber-300' : 'bg-zest' }}" style="width: {{ max(4, (int) round($subDays / 7 * 100)) }}%"></div>
                    </div>
                    @if($isOwner)
                        <a href="{{ route('more.plan') }}" wire:navigate @click="drawer = false"
                           class="relative mt-2.5 h-9 rounded-xl bg-zest text-forest-900 text-[13px] font-semibold flex items-center justify-center gap-1.5 transition hover:brightness-95">
                            Perpanjang paket
                        </a>
                    @endif
                @else
                    <div class="relative mt-2.5 text-[14px] font-bold">Paket aktif</div>
                    <div class="relative mt-0.5 text-[11px] text-white/60">
                        @if($tenant?->subscription_ends_at) Sampai {{ $tenant->subscription_ends_at->translatedFormat('j M Y') }} @else Langganan berjalan @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</aside>
