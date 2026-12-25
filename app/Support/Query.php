<?php

namespace App\Support;

/** Parameter alamat yang harus berupa teks. ?dari[]=x (tautan rusak, pemindai otomatis) dianggap kosong, bukan galat. */
class Query
{
    public static function text(string $key, string $default = ''): string
    {
        $value = request()->query($key);

        return is_string($value) ? $value : $default;
    }
}
