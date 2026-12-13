<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Validasi tampil dengan gaya & bahasa Tosellba, bukan balon bawaan browser, dan hilang saat kolom diperbaiki. */
class FormValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_form_tanpa_balon_validasi_browser(): void
    {
        foreach ($this->views() as $path => $html) {
            preg_match_all('/<form\b[^>]*wire:submit/', $html, $forms);
            foreach ($forms[0] as $form) {
                $this->assertStringContainsString('novalidate', $form, "Form tanpa novalidate di $path");
            }
        }
    }

    public function test_semua_pesan_error_menandai_kolomnya(): void
    {
        foreach ($this->views() as $path => $html) {
            // @error(...) yang langsung diikuti elemen pesan (bukan @error untuk kelas CSS)
            preg_match_all('/@error(\((?:[^()]|(?1))*\))\s*<(?:span|div|p)\b[^>]*/', $html, $tags);
            foreach ($tags[0] as $tag) {
                $this->assertStringContainsString('data-error="', $tag, "Pesan error tanpa data-error di $path");
            }
        }
    }

    public function test_pesan_validasi_indonesia_lengkap(): void
    {
        $keys = fn (string $lang, string $file) => array_keys(Arr::except(Arr::dot(require lang_path("$lang/$file.php")), ['custom.attribute-name.rule-name']));

        foreach (['validation', 'auth', 'passwords'] as $file) {
            $missing = array_diff($keys('en', $file), $keys('id', $file), ['attributes']);
            $this->assertSame([], array_values($missing), "Belum diterjemahkan di lang/id/$file.php");
        }
    }

    public function test_pesan_hilang_saat_kolom_diubah_dan_kolom_lain_tetap(): void
    {
        Livewire::test('auth.login')
            ->call('submit')
            ->assertSee('Email wajib diisi.')->assertSee('Kata sandi wajib diisi.')
            ->set('email', 'sfs')
            ->assertDontSee('Email wajib diisi.')->assertSee('Kata sandi wajib diisi.')
            ->call('submit')
            ->assertSee('Email belum benar. Contoh: nama@email.com.');
    }

    public function test_memilih_isi_dropdown_atau_tanggal_tidak_menutup_popup_yang_memuatnya(): void
    {
        // Daftarnya dipindah ke <body>; tanpa @click.stop, pop-up ber-`@click.outside` menganggapnya klik di luar lalu tertutup
        foreach (['select', 'date'] as $name) {
            $html = File::get(resource_path("views/components/ui/$name.blade.php"));
            $panel = substr($html, strpos($html, 'x-teleport="body"'));
            $this->assertStringContainsString('@click.stop', substr($panel, 0, strpos($panel, 'class="z-[70]')), $name);
        }
    }

    public function test_dropdown_mengikuti_ukuran_yang_diminta(): void
    {
        $button = fn (string $attr) => preg_match('/<button.*?class="([^"]*)"/s', Blade::render('<x-ui.select :options="[1 => \'A\']" '.$attr.' />'), $m) ? ' '.$m[1].' ' : '';

        $this->assertStringContainsString(' h-12 ', $button(''));
        $this->assertStringContainsString(' h-11 ', $button('class="h-11 text-sm"'));
        $this->assertStringNotContainsString(' h-12 ', $button('class="h-11 text-sm"'));
    }

    /** @return array<string, string> */
    private function views(): array
    {
        return collect(File::allFiles(resource_path('views')))
            ->mapWithKeys(fn ($f) => [$f->getRelativePathname() => $f->getContents()])->all();
    }
}
