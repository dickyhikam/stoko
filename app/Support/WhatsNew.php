<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

/** "Yang baru" (config/changelog.php): daftar pembaruan + penanda belum dibaca per akun (users.guide.changelog). */
class WhatsNew
{
    /** @return list<array{id: string, date: string, title: string, items: list<string>}> */
    public static function entries(): array
    {
        return array_values((array) config('changelog', []));
    }

    public static function latestId(): ?string
    {
        return self::entries()[0]['id'] ?? null;
    }

    /** Ada pembaruan yang belum dibaca? Pembaruan sebelum akun dibuat tidak dihitung. */
    public static function hasUnseen(?User $user): bool
    {
        $latest = self::entries()[0] ?? null;
        if (! $user || ! $latest) {
            return false;
        }
        if ($user->created_at && $user->created_at->gt(Carbon::parse($latest['date'])->endOfDay())) {
            return false;
        }

        return (($user->guide ?? [])['changelog'] ?? null) !== $latest['id'];
    }

    public static function markSeen(User $user): void
    {
        $guide = $user->guide ?? [];
        $guide['changelog'] = self::latestId();
        $user->forceFill(['guide' => $guide])->save();
    }
}
