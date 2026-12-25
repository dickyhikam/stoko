<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeocodeQcTest extends TestCase
{
    use RefreshDatabase;

    /** Nominatim tidak menjawab (timeout) -> 500, bukan pesan "Layanan peta sedang sibuk" */
    public function test_timeout_nominatim_jadi_500(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        config(['app.debug' => false]);
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $res = $this->actingAs($owner)->getJson('/alamat/cari?q=Jalan Mawar');
        $res->assertStatus(500);
        $this->assertSame('Server Error', $res->json('message'));
    }
}
