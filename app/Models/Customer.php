<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Customer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'phone', 'note', 'debt_balance', 'points'];

    public const FIELDS = ['name' => 'Nama', 'phone' => 'Nomor HP', 'note' => 'Catatan'];

    protected $casts = ['points' => 'integer'];

    /**
     * Aturan isian pelanggan, sama di kasir dan di halaman Pelanggan. Nomor yang sudah dipakai ditolak:
     * pelanggan yang tercatat dua kali membuat poin dan hutangnya terpecah.
     *
     * @return array{name: list<mixed>, phone: list<mixed>, note: list<mixed>}
     */
    public static function rules(?self $editing = null): array
    {
        return [
            'name'  => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', function (string $attribute, string $value, \Closure $fail) use ($editing) {
                $value = trim($value);
                if ($editing && $value === trim((string) $editing->phone)) {
                    return;   // nomor lama yang tidak rapi tidak menghalangi mengubah nama atau catatannya
                }
                if (! preg_match('/^[\d\s+\-]*$/', $value)) {
                    $fail('Nomor HP hanya boleh angka.');
                } elseif (mb_strlen($value) > 20) {
                    $fail('Nomor HP tidak boleh lebih dari 20 karakter.');
                } elseif ($twin = self::byPhone($value, $editing?->id)) {
                    $fail("Nomor ini sudah dipakai {$twin->name}.");
                }
            }],
            'note'  => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Pelanggan dengan nomor ini, ditulis bagaimanapun: 0812-345, 0812 345, atau +62812345. */
    public static function byPhone(string $phone, ?int $exceptId = null): ?self
    {
        $digits = preg_replace(['/\D/', '/^62/'], ['', '0'], $phone);
        if ($digits === '') {
            return null;
        }
        $variants = [$digits, preg_replace('/^0/', '62', $digits)];

        return self::query()->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->whereIn(DB::raw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '')"), $variants)->first();
    }

    protected static function booted(): void
    {
        // Kosong disimpan sebagai kosong sungguhan, bukan teks kosong
        static::saving(function (self $customer) {
            foreach (['phone', 'note'] as $field) {
                if ($customer->isDirty($field)) {
                    $customer->{$field} = trim((string) $customer->{$field}) ?: null;
                }
            }
        });
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function pointLogs(): HasMany
    {
        return $this->hasMany(CustomerPointLog::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** Sudah punya transaksi, pembayaran hutang, atau catatan poin? */
    public function hasHistory(): bool
    {
        return $this->sales()->exists() || $this->payments()->exists() || $this->pointLogs()->exists();
    }

    /** Hitung ulang saldo hutang dari sales yang belum lunas. */
    public function recalculateDebtBalance(): void
    {
        // Transaksi void tidak lagi menjadi hutang
        $debt = (int) $this->sales()->completed()->where('is_paid_off', false)->sum('debt_amount');
        $this->forceFill(['debt_balance' => $debt])->save();
    }
}
