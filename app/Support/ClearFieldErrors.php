<?php

namespace App\Support;

use Livewire\ComponentHook;

/**
 * Pesan error sebuah kolom dibuang begitu isinya diubah. Bawaan Livewire menyimpannya sampai validasi berikutnya,
 * sehingga "Email wajib diisi." tetap tampil padahal email sudah diketik. Berjalan sebelum updated*(), jadi
 * komponen yang memeriksa ulang saat mengetik (validateOnly) tetap bisa memasang pesan baru.
 * Pasangan di browser: resources/js/form-errors.js.
 */
class ClearFieldErrors extends ComponentHook
{
    public function update($propertyName, $fullPath, $newValue): void
    {
        foreach ($this->component->getErrorBag()->keys() as $key) {
            if ($key === $fullPath || str_starts_with($key, $fullPath.'.') || str_starts_with($fullPath, $key.'.')) {
                $this->component->resetErrorBag($key);
            }
        }
    }
}
