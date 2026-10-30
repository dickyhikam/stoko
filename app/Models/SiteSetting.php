<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pengaturan situs (landing page) kunci → nilai JSON. Milik situs, bukan milik toko. */
class SiteSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];
}
