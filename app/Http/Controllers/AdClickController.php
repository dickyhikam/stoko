<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use Illuminate\Support\Facades\Cache;

/** Buka link iklan sambil menghitung klik (sekali per pengguna per 30 menit). */
class AdClickController extends Controller
{
    public function __invoke(Ad $ad)
    {
        abort_unless($ad->isLive(), 404);

        if (Cache::add('ad-click:'.$ad->id.':'.auth()->id(), 1, now()->addMinutes(30))) {
            $ad->increment('clicks');
        }

        return redirect()->away($ad->url);
    }
}
