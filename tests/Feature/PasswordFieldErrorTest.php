<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Pesan "minimal 8 karakter" tidak boleh tertinggal setelah kata sandi diperbaiki. */
class PasswordFieldErrorTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_kata_sandi_hilang_setelah_diperbaiki_di_daftar(): void
    {
        Livewire::test('auth.register')
            ->set('name', 'Bu Sri')->set('email', 'sri@example.test')
            ->set('password', 'Test@12')->call('submit')->assertHasErrors('password')
            ->set('password', 'Test@12345')->assertHasNoErrors('password')
            ->set('password', 'pendek')->assertHasErrors('password');
    }

    public function test_error_kata_sandi_hilang_setelah_diperbaiki_di_tambah_kasir(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($owner)->test('more.users')
            ->set('name', 'Kasir')->set('email', 'kasir@example.test')
            ->set('password', '123')->call('add')->assertHasErrors('password')
            ->set('password', 'Kasir@2026')->assertHasNoErrors('password');
    }

    public function test_reset_kata_sandi_konfirmasi_diperbaiki(): void
    {
        Livewire::test('auth.reset-password', ['token' => 'x'])
            ->set('email', 'a@example.test')
            ->set('password', 'Test@12345')->set('password_confirmation', 'Beda@12345')
            ->call('submit')->assertHasErrors('password')
            ->set('password_confirmation', 'Test@12345')->assertHasNoErrors('password');
    }
}
