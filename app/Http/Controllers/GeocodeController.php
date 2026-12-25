<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Perantara ke Nominatim (OpenStreetMap) untuk cari alamat & alamat dari titik peta.
 * Lewat server supaya sesuai aturan pemakaian Nominatim: identitas aplikasi di
 * User-Agent, hasil di-cache, dan dibatasi (throttle di route). Bukan autocomplete —
 * pencarian hanya saat pengguna menekan Cari.
 */
class GeocodeController extends Controller
{
    private const BASE = 'https://nominatim.openstreetmap.org';

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:150']])['q']);

        $results = Cache::remember('geo:s:'.md5(mb_strtolower($q)), now()->addDay(), function () use ($q) {
            $res = $this->ask('/search', [
                'q' => $q, 'format' => 'jsonv2', 'countrycodes' => 'id', 'limit' => 6, 'accept-language' => 'id',
            ]);

            return $res?->successful() ? collect($res->json())->map(fn ($r) => [
                'label' => (string) ($r['display_name'] ?? ''),
                'lat'   => (float) $r['lat'],
                'lng'   => (float) $r['lon'],
            ])->values()->all() : null;
        });

        if ($results === null) {
            Cache::forget('geo:s:'.md5(mb_strtolower($q)));
            return response()->json(['message' => 'Layanan peta sedang sibuk, coba lagi sebentar.'], 503);
        }

        return response()->json(['results' => $results]);
    }

    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        // Dibulatkan ~11 m supaya cache kena untuk titik yang berdekatan
        $lat = round((float) $data['lat'], 4);
        $lng = round((float) $data['lng'], 4);

        $label = Cache::remember("geo:r:$lat,$lng", now()->addWeek(), function () use ($lat, $lng) {
            $res = $this->ask('/reverse', [
                'lat' => $lat, 'lon' => $lng, 'format' => 'jsonv2', 'zoom' => 18, 'accept-language' => 'id',
            ]);

            return $res?->successful() ? (string) ($res->json('display_name') ?? '') : null;
        });

        if ($label === null) {
            Cache::forget("geo:r:$lat,$lng");
            return response()->json(['message' => 'Alamat untuk titik ini belum bisa diambil.'], 503);
        }

        return response()->json(['label' => $label]);
    }

    /** Null kalau layanan peta tidak menjawab (lambat atau tidak terjangkau): pemanggil membalas pesan yang sama dengan saat ia menjawab galat. */
    private function ask(string $path, array $query): ?Response
    {
        try {
            return Http::timeout(8)->withHeaders([
                'User-Agent' => config('app.name', 'Tosellba').'/1.0 (+'.config('app.url').')',
            ])->get(self::BASE.$path, $query);
        } catch (ConnectionException $e) {
            return null;
        }
    }
}
