<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Support\TableQr;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class TableQrController extends Controller
{
    /** Halaman cetak QR: semua meja aktif, atau satu meja lewat ?id= */
    public function show(Request $request)
    {
        $tables = DiningTable::active()->ordered()
            ->when($request->integer('id'), fn ($q, $id) => $q->whereKey($id))
            ->get();

        abort_if($tables->isEmpty(), 404);

        return view('fnb.table-qr', [
            'tenant' => TenantContext::current(),
            'cards'  => $tables->map(fn ($t) => ['name' => $t->name, 'svg' => TableQr::svg($t)]),
        ]);
    }
}
