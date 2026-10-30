<?php

use App\Services\VoucherService;
use App\Support\TenantContext;
use Livewire\Component;

/** Kolom "Punya kode voucher?" di halaman Paket & Paket Habis. Kode dicek di sini, lalu dipasang di halaman bayar. */
new class extends Component
{
    public string $code = '';

    public function redeem(VoucherService $vouchers): void
    {
        abort_unless(TenantContext::role() === 'owner', 403);
        $this->validate(['code' => ['required', 'string', 'max:30']], [], ['code' => 'Kode voucher']);

        $voucher = $vouchers->resolve($this->code, TenantContext::current());
        $this->redirectRoute('billing.checkout', ['plan' => $vouchers->planFor($voucher), 'voucher' => $voucher->code], navigate: false);
    }
};
?>

<form wire:submit="redeem" class="rounded-[22px] bg-white border border-dashed border-forest-900/20 p-4 sm:p-5">
    <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
        <div class="flex items-center gap-3 sm:flex-1 min-w-0">
            <span class="w-11 h-11 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="ticket" class="w-5 h-5" /></span>
            <div class="min-w-0">
                <div class="font-semibold text-[14px]">Punya kode voucher?</div>
                <div class="text-[12.5px] text-forest-900/55">Potongan harga atau gratis langganan dari tim Tosellba.</div>
            </div>
        </div>
        <div class="flex gap-2 sm:w-[300px]">
            <label for="owner-voucher" class="sr-only">Kode voucher</label>
            <input id="owner-voucher" type="text" wire:model="code" maxlength="30" autocomplete="off" autocapitalize="characters" spellcheck="false"
                   placeholder="Kode voucher"
                   class="min-w-0 flex-1 h-11 rounded-full border-forest-900/10 bg-canvas px-4 font-mono uppercase tracking-wide text-[14px] placeholder:normal-case placeholder:tracking-normal placeholder:font-sans focus:border-forest-700 focus:ring-4 focus:ring-zest/40
                          @error('code') border-rose-300 bg-rose-50/50 @enderror">
            <button type="submit" wire:loading.attr="disabled" wire:target="redeem"
                    class="tap shrink-0 h-11 px-5 rounded-full bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">
                <span wire:loading.remove wire:target="redeem">Pakai</span>
                <span wire:loading wire:target="redeem">Cek…</span>
            </button>
        </div>
    </div>
    @error('code')<p class="mt-2 sm:text-right text-[12px] text-rose-600">{{ $message }}</p>@enderror
</form>
