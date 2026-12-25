<?php

namespace App\Support\Concerns;

use App\Models\Customer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Renderless;

/**
 * Cari & tambah pelanggan dari kasir warung dan tagihan meja (pasangan resources/js/customer-picker.js).
 * Ada di semua paket, seperti halaman Pelanggan; yang berbayar hanya mencatat hutangnya.
 */
trait FindsCustomers
{
    #[Renderless]
    public function searchMembers(string $q): array
    {
        $q = trim($q);

        return Customer::where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('phone', 'like', '%'.$q.'%'))
            ->orderBy('name')->limit(8)->get()->map(fn ($c) => $this->customerRow($c))->all();
    }

    /** @return array{ok:bool, message?:string, member?:array} */
    #[Renderless]
    public function addMember(string $name, string $phone = ''): array
    {
        $v = Validator::make(['name' => trim($name), 'phone' => trim($phone) ?: null], Arr::only(Customer::rules(), ['name', 'phone']),
            [], ['name' => 'Nama pelanggan', 'phone' => 'Nomor HP']);
        if ($v->fails()) {
            return ['ok' => false, 'message' => $v->errors()->first()];
        }

        return ['ok' => true, 'member' => $this->customerRow(Customer::create($v->validated())->refresh())];
    }

    private function customerRow(Customer $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'points' => (int) $c->points, 'debt' => (int) $c->debt_balance];
    }
}
