<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Kesimpulan ("Hasilnya") dan saran Analisa usaha dalam kalimat biasa, dirangkai dari angka BusinessAnalysis.
 *
 * Aturan menulisnya: sebut angkanya, bilang apa yang bisa dilakukan, jangan menyalahkan, dan diam kalau datanya belum cukup.
 */
final class BusinessAdvice
{
    /** @var list<array{tone:string, icon:string, title:string, text:string, action:?array}> */
    private array $results = [];

    /** @var list<array{tone:string, icon:string, title:string, text:string, action:?array, rank:int, value:int}> */
    private array $todos = [];

    private function __construct(private readonly array $a) {}

    /** @return array{results:list<array>, todos:list<array>} */
    public static function from(array $a): array
    {
        $self = new self($a);
        $self->verdict();
        $self->payback();
        $self->spendable();
        $self->trend();
        $self->strengths();
        $self->dataToFix();
        $self->losses();
        $self->opportunities();

        return [
            'results' => $self->results,
            // Yang membuat angkanya keliru dulu, lalu yang merugikan, lalu yang paling besar rupiahnya
            'todos'   => collect($self->todos)->sortBy([['rank', 'asc'], ['value', 'desc']])->values()->all(),
        ];
    }

    /** Spasinya tidak bisa terpotong, supaya "Rp" dan angkanya selalu sebaris di layar sempit. */
    public static function rp(float|int $n): string
    {
        return ($n < 0 ? '-' : '')."Rp\u{A0}".number_format(abs(round($n)), 0, ',', '.');
    }

    /** Angka perkiraan dibulatkan (606.312 → 606.000), supaya tidak terlihat lebih pasti dari sebenarnya. */
    public static function about(float|int $n): string
    {
        $step = match (true) {
            abs($n) >= 10_000_000 => 100_000,
            abs($n) >= 1_000_000  => 10_000,
            abs($n) >= 10_000     => 1_000,
            default               => 100,
        };

        return self::rp(round($n / $step) * $step);
    }

    /** "A, B, dan C"; lebih dari $max diringkas jadi "A, B, dan 4 lainnya". */
    private static function names(iterable $names, int $max = 3): string
    {
        $names = collect($names)->values();
        if ($names->count() > $max) {
            $names = $names->take($max - 1)->push($names->count() - $max + 1 .' lainnya');
        }

        return $names->count() < 3 ? $names->implode(' dan ') : $names->slice(0, -1)->implode(', ').', dan '.$names->last();
    }

    private static function link(string $label, string $route, mixed $params = []): array
    {
        return ['label' => $label, 'url' => route($route, $params)];
    }

    private function result(string $tone, string $icon, string $title, string $text, ?array $action = null): void
    {
        $this->results[] = compact('tone', 'icon', 'title', 'text', 'action');
    }

    /** @param  int  $rank  1 = datanya perlu dibetulkan, 2 = sedang merugi, 3 = peluang */
    private function todo(int $rank, int|float $value, string $tone, string $icon, string $title, string $text, ?array $action = null): void
    {
        $this->todos[] = compact('tone', 'icon', 'title', 'text', 'action', 'rank') + ['value' => (int) $value];
    }

    /** "menu" / "barang" */
    private function thing(): string
    {
        return mb_strtolower(BusinessType::term('product'));
    }

    private function monthName(?Carbon $month = null): string
    {
        $month ??= $this->a['month'];

        return $month->translatedFormat($month->isSameYear(now()) ? 'F' : 'F Y');
    }

    private function group(string $key): Collection
    {
        return $this->a['items']['groups'][$key] ?? collect();
    }

    private function losing(): bool
    {
        return in_array($this->a['verdict'], ['down', 'loss'], true);
    }

    // ===== Hasilnya =====

    private function verdict(): void
    {
        $a = $this->a;
        $c = $a['coverage'];
        $costs = ['label' => 'Isi biaya', 'event' => 'open-costs'];
        $covered = match (true) {
            ! $c                           => '',
            $c['done'] && $a['running']    => 'Biaya sebulan penuh sudah tertutup sejak tanggal '.$c['date']->day.'.',
            $c['done']                     => 'Biaya sebulan sudah tertutup sejak tanggal '.$c['date']->day.'.',
            $c['date'] !== null            => 'Biaya sebulan penuh kira-kira tertutup tanggal '.$c['date']->day.'.',
            default                        => '',
        };
        $once = collect($a['once']);
        $onceTotal = $once->sum('full');
        $onceNote = $onceTotal > 0 ? ' Sudah termasuk biaya sekali saja '.self::rp($onceTotal).'.' : '';

        match ($a['verdict']) {
            'unsure' => $this->result('warn', 'alert', 'Laba belum bisa dipastikan', max(1, (int) round($a['unknown'] * 100)).'% penjualan '.($a['running'] ? 'bulan ini' : $this->monthName())
                .' belum ada harga modalnya, jadi untungnya kelihatan lebih besar dari sebenarnya.', $this->costAction()),
            'unfilled' => $this->result('warn', 'wallet', 'Biaya bulanan belum diisi', 'Angka di atas belum dipotong sewa, gaji, dan listrik. Isi sekali saja, sekitar 1 menit, nanti kelihatan untung atau ruginya.', $costs),
            'early' => $this->result('info', 'hourglass', $a['running'] ? 'Masih terlalu awal untuk disimpulkan' : 'Datanya terlalu sedikit untuk disimpulkan',
                $a['running'] ? 'Bulan ini baru '.$a['fullOpen'].' hari jualan penuh. Untung atau ruginya disimpulkan setelah '.BusinessAnalysis::MIN_DAYS.' hari.' : 'Hanya '.$a['fullOpen'].' hari jualan yang tercatat di '.$this->monthName().'.'),
            'up' => $this->result('good', 'trend-up', 'Arahnya untung', trim('Kalau penjualannya tetap seperti sekarang, akhir bulan untung sekitar '.self::about($a['forecast']).'. '.$covered).$onceNote),
            'down' => $this->result('bad', 'trend-down', 'Arahnya rugi', 'Kalau penjualannya tetap seperti sekarang, sampai akhir bulan masih kurang sekitar '.self::about(-$a['forecast']).' untuk menutup biaya.'
                .($onceTotal >= -$a['forecast'] && $onceTotal > 0 ? ' Penyebabnya biaya sekali saja: '.self::names($once->pluck('name')).' '.self::rp($onceTotal).'.' : $onceNote)),
            'profit' => $this->result('good', 'trend-up', $this->monthName().' untung '.self::rp($a['net']), trim($covered.$onceNote) ?: 'Penjualannya sudah menutup semua biaya.'),
            'loss' => $this->result('bad', 'trend-down', $this->monthName().' rugi '.self::rp(-$a['net']), $onceTotal > 0 && $a['net'] + $onceTotal >= 0
                ? 'Penyebabnya biaya sekali saja: '.self::names($once->pluck('name')).' '.self::rp($onceTotal).'. Tanpa itu, untung '.self::rp($a['net'] + $onceTotal).'.'
                : ($a['gross'] > 0 ? 'Sisa penjualan setelah modal baru menutup '.($c['percent'] ?? 0).'% dari biayanya.' : 'Harga jualnya belum menutup modal, jadi belum ada sisa untuk biaya.').$onceNote),
        };

        if ($a['gap']) {
            [$from, $to] = $a['gap'];
            $this->result('warn', 'calendar', 'Tidak ada penjualan tercatat '.$from->day.($from->day === $to->day ? '' : '-'.$to->day).' '.$this->monthName($from),
                'Kalau sebenarnya tetap buka tapi tidak dicatat di aplikasi, hasil bulan ini lebih kecil dari yang sebenarnya.');
        }
    }

    private function payback(): void
    {
        $p = $this->a['payback'];
        if (! $p || ! $this->a['newest']) {
            return;
        }
        match ($p['state']) {
            'done' => $this->result('good', 'check', 'Modal awal sudah kembali', 'Laba yang terkumpul sudah melewati modal '.self::rp($p['capital']).' sejak '.$this->monthName($p['since']).'.'),
            'months' => $this->result($p['months'] > 24 ? 'info' : 'good', 'history', 'Modal awal kembali '.($p['months'] > 60 ? 'lebih dari 5 tahun lagi' : 'sekitar '.max(1, $p['months']).' bulan lagi'),
                'Sudah kembali '.$p['percent'].'% dari '.self::rp($p['capital']).'. Dengan catatan labanya tidak dipakai untuk keperluan lain.'),
            'never' => $this->result('warn', 'history', 'Modal awal belum bisa diperkirakan kembali', 'Beberapa bulan terakhir belum ada laba yang bisa dipakai menutupnya.'),
            default => null,   // belum cukup data: dijelaskan di kartu Balik modal
        };
    }

    /** "Boleh ambil berapa?": seluruh laba rata-rata, dijadikan per minggu. */
    private function spendable(): void
    {
        // Biaya sekali saja bulan ini (beli freezer) juga dibayar dari laba, jadi tidak boleh ikut diambil
        $month = ($this->a['pace'] ?? 0) - collect($this->a['once'])->sum('full');
        $week = (int) (floor($month / 30 * 7 / 10_000) * 10_000);
        $from = $this->a['paceFrom'];
        if ($week > 0 && $this->a['newest'] && ! $this->losing()) {
            $this->result('info', 'wallet', 'Boleh diambil paling banyak '.self::rp($week).' seminggu', 'Itu seluruh labanya, dihitung dari rata-rata sejak '.$from->translatedFormat('j F').'. Lebih dari itu berarti uang belanja '.($this->a['fnb'] ? 'bahan' : 'barang').' ikut terpakai.');
        }
    }

    private function trend(): void
    {
        $t = $this->a['trend'];
        if (! $t) {
            return;
        }
        $percent = (int) round(abs($t['percent']));
        $before = $this->monthName($t['month']);
        $text = 'Rata-rata '.self::about($this->a['perDay']).' per hari buka, '.$before.' '.self::about($t['perDay']).'.';
        match (true) {
            $percent < 5        => $this->result('info', 'chart', 'Penjualan per hari hampir sama dengan '.$before, $text),
            $t['percent'] > 0   => $this->result('good', 'trend-up', 'Penjualan per hari naik '.$percent.'% dari '.$before, $text),
            default             => $this->result('warn', 'trend-down', 'Penjualan per hari turun '.$percent.'% dari '.$before, $text),
        };
    }

    private function strengths(): void
    {
        $best = $this->a['items']['best'];
        if ($this->a['ready'] && $best['of'] >= 6) {
            $this->result('info', 'sparkles', 'Andalan: '.self::names($best['names']), ($best['share'] >= .2 ? round($best['share'] * 100).'% untung datang dari 3 '.$this->thing().' ini.' : 'Tiga '.$this->thing().' ini penyumbang untung terbesar.').' Jangan sampai habis.');
        }

        $h = $this->a['hours'];
        if ($h && $h['peaks']) {
            $range = fn ($r) => $r[0].'-'.$r[1];
            $day = fn (int $d) => Carbon::now()->startOfWeek()->addDays($d - 1)->translatedFormat('l');
            $text = round($h['share'] * 100).'% pembeli datang di jam itu.'
                .($h['best'] ? ' Hari paling ramai '.$day($h['best']).', paling sepi '.$day($h['worst']).'.' : '')
                .($h['quiet'] ? ' Jam '.$range($h['quiet']).' paling sepi, pas untuk '.($this->a['fnb'] ? 'belanja dan siap-siap.' : 'menata barang.') : '');
            $this->result('info', 'clock', 'Paling ramai jam '.implode(' dan ', array_map($range, $h['peaks'])), $text);
        }
    }

    // ===== Saran =====

    /** Tombol untuk mengisi harga modal yang masih kosong. */
    private function costAction(): array
    {
        $first = $this->group('unknown')->first();

        return match (true) {
            $this->a['fnb'] => self::link('Isi resep & modal', 'fnb.ingredients', ['tab' => 'resep']),
            $first !== null => self::link('Isi harga modal', 'products.edit', $first['id']),
            default         => self::link('Isi harga modal', 'products'),
        };
    }

    /** Angka yang kosong atau kelihatan salah ketik: dibetulkan dulu, karena semua hitungan lain ikut keliru. */
    private function dataToFix(): void
    {
        foreach ($this->a['items']['typos'] as $t) {
            $r = $t['items'][0];
            $many = count($t['items']) > 1;
            $effect = $many
                ? 'Karena itu '.count($t['items']).' '.$this->thing().' terlihat dijual di bawah modal: '.self::names(array_column($t['items'], 'name')).'.'
                : 'Modal '.$r['name'].' jadi '.self::rp($r['cost']).', padahal dijual '.self::rp($r['price']).'.';
            $t['ingredient']
                ? $this->todo(1, $r['cost'], 'bad', 'alert', 'Cek harga '.$t['ingredient']['name'], 'Tertulis '.$t['ingredient']['pack'].'. '.$effect.' Biasanya ini salah ketik.', self::link('Cek harga bahan', 'fnb.ingredients'))
                : $this->todo(1, $r['cost'], 'bad', 'alert', 'Cek harga modal '.$r['name'], 'Tertulis '.self::rp($r['cost']).', padahal dijual '.self::rp($r['price']).'. Biasanya ini salah ketik.', self::link('Cek harganya', 'products.edit', $r['id']));
        }

        $unknown = $this->group('unknown');
        if ($unknown->isNotEmpty()) {
            $this->todo(1, $unknown->sum('amount'), 'warn', 'alert', $unknown->count().' '.$this->thing().' belum ada harga modalnya',
                'Terjual '.self::about($unknown->sum('amount')).' dan semuanya terhitung untung. Isi dulu: '.self::names($unknown->pluck('name')).'.', $this->costAction());
        }
    }

    /** Yang membuat usaha merugi sekarang. */
    private function losses(): void
    {
        $a = $this->a;
        $typos = collect($a['items']['typos'])->flatMap(fn ($t) => array_column($t['items'], 'id'))->all();
        $loss = $this->group('loss')->whereNotIn('id', $typos)->sortByDesc(fn ($r) => -$r['unit'] * $r['qty'])->values();
        if ($loss->isNotEmpty()) {
            $r = $loss->first();
            $value = $loss->sum(fn ($r) => -$r['unit'] * $r['qty']);
            $one = $loss->count() === 1;
            $this->todo(2, $value, 'bad', 'trend-down', self::names($loss->pluck('name')).' dijual di bawah modal',
                ($one ? 'Dijual '.self::rp($r['price']).', modalnya '.self::rp($r['cost']).'. Setiap terjual rugi '.self::rp(-$r['unit']).'. '
                      : 'Setiap terjual rugi: '.$loss->take(3)->map(fn ($r) => $r['name'].' '.self::rp(-$r['unit']))->implode(', ').'. ')
                .($a['fnb'] ? 'Naikkan harganya atau kurangi takaran'.($one && $r['top'] ? ' '.$r['top']['name'].', bahan termahalnya' : '').'.' : 'Biasanya harga belinya sudah naik, harga jualnya belum ikut.'),
                self::link($one ? 'Ubah harganya' : 'Ubah '.$r['name'], 'products.edit', $r['id']));
        }

        // Rugi karena biaya sekali saja (beli freezer) tidak perlu dikejar dengan jualan lebih banyak
        $once = collect($a['once'])->sum('full');
        $short = -($a['running'] ? (int) $a['forecast'] : $a['net']);
        if (! $this->losing() || $once >= $short) {
            return;
        }
        $costs = ['label' => 'Lihat biaya', 'event' => 'open-costs'];
        $biggest = collect($a['costs'])->where('period', '!=', 'once')->first();
        $cut = $biggest ? ' Biaya terbesar: '.$biggest['name'].' '.self::rp($biggest['monthly']).' sebulan.' : '';
        if ($a['need'] === null || $a['need'] <= $a['perDay']) {
            if ($a['gross'] <= 0 && $a['discount'] > 0 && $a['gross'] + $a['discount'] > 0) {
                $this->todo(2, $short, 'bad', 'ticket', 'Potongan harga melebihi untungnya', 'Potongan harganya '.self::rp($a['discount']).', padahal untungnya sebelum dipotong '.self::rp($a['gross'] + $a['discount']).'. Batasi dulu potongannya.');
            } elseif ($a['gross'] <= 0 && $this->group('loss')->isNotEmpty()) {
                $this->todo(2, $short, 'bad', 'alert', 'Harga jual belum menutup modal', 'Menambah pembeli belum menolong selama harga jualnya di bawah modal. Betulkan dulu harga '.$this->thing().' yang rugi.');
            }

            return;
        }
        $diff = $a['need'] - $a['perDay'];
        $this->todo(2, $short, 'bad', 'wallet', 'Perlu jualan '.self::about($a['need']).' sehari supaya tidak rugi', 'Sekarang rata-rata '.self::about($a['perDay']).'. '.($diff <= $a['perDay'] * .3
            ? 'Kurangnya setara '.max(1, (int) ceil($diff / max(1, $a['basket']))).' pembeli lagi sehari.'
            : 'Selisihnya besar, jadi menambah jualan saja berat. Lihat dulu biaya yang bisa dikurangi.'.$cut), $costs);
    }

    /** Peluang menambah laba, yang paling besar rupiahnya dulu. */
    private function opportunities(): void
    {
        $a = $this->a;
        $items = $a['items'];
        $fnb = $a['fnb'];
        $perMonth = 30 / $a['window']['days'];

        if ($a['ready']) {
            $fnb ? $this->thinMenu() : $this->thinGoods($perMonth);
            if (! $this->losing()) {
                $this->upsell($items, $fnb);
            }
        }

        foreach ($items['ojol'] as $code => $o) {
            // Uang yang hilang dibanding jual langsung, dari penjualan lewat aplikasi itu bulan ini
            $lost = ($a['ojol'][$code]['sales'] ?? 0) * $o['received'] / max(1, $o['price']) * (1 / max(.01, $o['ratio']) - 1);
            $this->todo(3, $lost, 'warn', 'percent', 'Harga '.$o['name'].' belum menutup potongannya',
                $o['item'].' dijual '.self::rp($o['price']).' di '.$o['name'].', yang sampai ke Anda '.self::rp($o['received']).'. Jual langsung dapat '.self::rp($o['direct']).'. Naikkan harga ojolnya sekitar '.$o['markup'].'% dari harga biasa.',
                self::link('Atur harga ojol', 'menu.channels'));
        }

        $stuck = $items['stuck'];
        if ($stuck->isNotEmpty() && $a['newest']) {
            $months = fn ($r) => $r['cover'] === null ? 'belum laku' : ($r['cover'] >= 365 ? 'cukup lebih dari setahun' : 'cukup '.max(2, (int) round($r['cover'] / 30)).' bulan');
            $this->todo(3, $stuck->sum('stockValue') * .3, 'warn', 'package', $stuck->count() === 1 ? 'Stok '.$stuck->first()['name'].' menumpuk' : self::about($stuck->sum('stockValue')).' uang Anda diam di '.$stuck->count().' barang',
                $stuck->count() === 1
                    ? 'Nilainya '.self::rp($stuck->first()['stockValue']).', '.$months($stuck->first()).'. Habiskan dulu, jangan belanja lagi.'
                    : $stuck->take(3)->map(fn ($r) => $r['name'].' ('.$months($r).')')->implode(', ').($stuck->count() > 3 ? ', dan lainnya' : '').'. Habiskan dulu, jangan belanja lagi.');
        }
        $idle = $this->group('idle');
        if ($fnb && $a['ready'] && $idle->isNotEmpty()) {
            $this->todo(3, 0, 'info', 'ban', $idle->count().' menu tidak terjual sama sekali dalam '.$a['window']['days'].' hari', self::names($idle->pluck('name'), 4).'. Kalau bahannya cepat basi, lebih baik disembunyikan dari daftar menu.', self::link('Buka daftar menu', 'products'));
        }

        if ($a['shrink'] > 0 && $a['hpp'] > 0 && $a['shrink'] >= $a['hpp'] * .02) {
            $this->todo(3, $a['shrink'] * .5, 'warn', 'package', ($fnb ? 'Bahan susut ' : 'Barang hilang atau rusak ').self::rp($a['shrink']), $fnb
                ? 'Setara '.round($a['shrink'] / $a['hpp'] * 100).'% modal bahan. Cek takaran, cara menyimpan, dan bahan yang belum masuk resep.'
                : 'Setara '.round($a['shrink'] / $a['hpp'] * 100).'% modal barang. Cek tanggal kedaluwarsa, dan hitung stok lebih sering untuk barang yang mudah hilang.',
                $fnb ? self::link('Lihat hitung sisa', 'fnb.counts') : self::link('Lihat riwayat stok', 'reports.stock'));
        }
        if ($a['gross'] > 0 && $a['discount'] >= $a['gross'] * .1) {
            $this->todo(3, $a['discount'] * .3, 'info', 'ticket', 'Potongan harga '.self::rp($a['discount']).' '.($a['running'] ? 'bulan ini' : 'di '.$this->monthName()),
                'Setara '.round($a['discount'] / $a['gross'] * 100).'% dari sisa penjualan setelah modal. Coba batasi untuk pembeli yang belanjanya banyak.');
        }
        if ($a['newest'] && $a['debt']->total > 0) {
            $this->todo(3, $a['debt']->total * .5, 'info', 'users', 'Hutang pelanggan '.self::rp($a['debt']->total).' dari '.$a['debt']->people.' orang', 'Sudah terhitung sebagai penjualan, tapi uangnya belum Anda terima.', self::link('Lihat daftarnya', 'customers'));
        }
    }

    /** Warung: laris tapi untungnya tipis → harga naik bertahap, atau takaran bahan termahalnya dikurangi. */
    private function thinMenu(): void
    {
        foreach ($this->group('thin')->take(3) as $r) {
            $cut = 'urangi sedikit takaran'.($r['top'] ? ' '.$r['top']['name'].', bahan termahalnya' : 'nya').'.';
            $this->todo(3, $r['raise']['gain'] ?? 0, 'warn', 'percent', $r['name'].' laris, tapi untungnya cuma '.round($r['margin'] * 100).'%', 'Dijual '.self::rp($r['price']).', modalnya '.self::rp($r['cost']).'. '.($r['raise']
                ? 'Kalau harganya naik bertahap ke '.self::rp($r['raise']['price']).' dan pembelinya tetap, untung tambah sekitar '.self::about($r['raise']['gain']).' sebulan. Atau k'.$cut
                : 'Naikkan harganya sedikit demi sedikit, dan k'.$cut), self::link('Ubah harganya', 'products.edit', $r['id']));
        }
    }

    /** Toko: untungnya jauh di bawah barang sejenis → harga jual atau suppliernya perlu dicek. */
    private function thinGoods(float $perMonth): void
    {
        $thin = $this->group('thin');
        if ($thin->isEmpty()) {
            return;
        }
        $list = $thin->take(3)->map(fn ($r) => $r['name'].' '.round($r['margin'] * 100).'% ('.($r['category'] ?: 'barang').' lain rata-rata '.round($r['peers'] * 100).'%)');
        $this->todo(3, $thin->sum(fn ($r) => ($r['peers'] - $r['margin']) * $r['price'] * $r['qty']) * $perMonth, 'warn', 'percent', self::names($thin->pluck('name')).' laris, tapi untungnya tipis',
            'Untungnya '.$list->implode(', ').'. Cek harga jualnya, atau cari supplier yang lebih murah.',
            self::link($thin->count() === 1 ? 'Ubah harganya' : 'Ubah '.$thin->first()['name'], 'products.edit', $thin->first()['id']));
    }

    /** Menawarkan yang sudah terbukti ada pembelinya. Tidak muncul saat sedang rugi: yang perlu dibereskan dulu bukan ini. */
    private function upsell(array $items, bool $fnb): void
    {
        if ($o = $items['addon']) {
            $this->todo(3, $o['gain'], 'info', 'gift', 'Tawarkan '.$o['name'].' ke pembeli lain', round($o['share'] * 100).' dari 100 pembeli sudah membelinya. Kalau 10 orang lagi dari tiap 100 ikut beli, untung tambah sekitar '.self::about($o['gain']).' sebulan. '
                .($fnb ? 'Coba tanya saat mencatat pesanan: "Sekalian '.$o['name'].'?"' : 'Taruh dekat kasir supaya gampang diambil.'));
        }
        $promo = $this->group('promo')->where('unit', '>', 0)->sortByDesc('unit')->take(3);
        if ($promo->isNotEmpty()) {
            $this->todo(3, 1, 'info', 'sparkles', 'Untung besar tapi kurang laris: '.self::names($promo->pluck('name')), $fnb
                ? 'Taruh di urutan atas daftar menu atau tawarkan ke langganan. Satu porsi '.$promo->first()['name'].' untungnya '.self::rp($promo->first()['unit']).'.'
                : 'Taruh di tempat yang gampang terlihat. Satu '.$promo->first()['name'].' untungnya '.self::rp($promo->first()['unit']).'.');
        }
    }
}
