<?php

namespace Tests\Qc\BarangStok;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe keenam: id bukan angka di alamat, file xlsx di import, kotak Jumlah. Hanya mencetak pengamatan. */
class ProbeFTest extends TestCase
{
    use RefreshDatabase;

    public function test_w_id_bukan_angka(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        foreach (['/barang/abc/ubah', '/pembelian/abc', '/opname/abc', '/barang/999999/ubah', '/pembelian/999999', '/opname/999999'] as $url) {
            $res = $this->actingAs($user)->get($url);
            fwrite(STDERR, "\n[W] GET $url → ".$res->getStatusCode().($res->exception ? ' ('.class_basename($res->exception).')' : ''));
        }
        fwrite(STDERR, "\n");
        $this->assertTrue(true);
    }

    public function test_x_import_file_xlsx(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $c = Livewire::actingAs($user)->test('products.import')
            ->set('file', $this->fakeUpload("PK\x03\x04 bukan csv", 'daftar.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        fwrite(STDERR, "\n[X] unggah .xlsx: ".json_encode($c->errors()->toArray(), JSON_UNESCAPED_UNICODE)."\n");
        $this->assertTrue(true);
    }

    public function test_y_import_angka_minus_dan_header_salah(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $csv = "Nama,Harga beli,Harga jual,Stok\nGula,-5000,12000,-3\nKopi,1000,0,5\n";
        $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv));
        fwrite(STDERR, "\n[Y] rows=".json_encode(array_map(fn ($r) => [$r['name'], $r['purchase_price'], $r['selling_price'], $r['stock']], $c->get('rows'))).' errors='.json_encode($c->get('errors_list'), JSON_UNESCAPED_UNICODE)."\n");
        $csv2 = "Produk,Modal,Jual,Qty\nGula,5000,12000,3\n";
        $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv2));
        fwrite(STDERR, "[Y] header tak dikenal: rows=".count($c->get('rows')).' errors='.json_encode($c->get('errors_list'), JSON_UNESCAPED_UNICODE)."\n");
        $this->assertTrue(true);
    }
}
