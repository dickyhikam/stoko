<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    /**
     * Buat user dengan tenant + role. Sekaligus set tenant context aktif.
     *
     * @return array{0: User, 1: Tenant}
     */
    protected function makeUserWithTenant(string $role = 'owner', ?string $tenantName = null): array
    {
        $user = User::create([
            'name'     => 'Tester ' . Str::random(4),
            'email'    => Str::lower(Str::random(8)) . '@example.test',
            'password' => 'password',
        ]);

        $tenant = Tenant::create([
            'name'          => $tenantName ?? ('Toko ' . Str::random(4)),
            'slug'          => Str::slug('toko-' . Str::random(6)),
            'owner_user_id' => $user->id,
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => $role,
        ]);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        TenantContext::set($tenant, $role);

        return [$user, $tenant];
    }

    /**
     * Fake UploadedFile (Illuminate\Http\Testing\File) berisi $content.
     * Cocok untuk `Livewire::test(...)->set('file', $this->fakeUpload(...))`.
     */
    protected function fakeUpload(string $content, string $filename = 'test.csv', string $mime = 'text/csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $content)
            ->mimeType($mime);
    }
}
