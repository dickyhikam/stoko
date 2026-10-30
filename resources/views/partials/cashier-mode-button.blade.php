{{-- Masuk mode kasir dari halaman jual (owner/admin; akun kasir selalu di mode kasir) --}}
@if(\App\Support\CashierMode::canToggle() && ! \App\Support\CashierMode::active())
    <form method="post" action="{{ route('cashier-mode') }}" class="shrink-0">@csrf
        <button type="submit" data-tour="cashier-mode" title="Layar penuh khusus transaksi" aria-label="Mode kasir"
                class="sell-btn tap h-12 w-12 xl:w-auto xl:px-4 rounded-full bg-forest-900 text-white hover:bg-forest-800 text-[13px] font-semibold flex items-center justify-center gap-2 transition">
            <x-icon name="monitor" class="w-[18px] h-[18px] text-zest" />
            <span class="sell-label hidden xl:inline">Mode kasir</span>
        </button>
    </form>
@endif
