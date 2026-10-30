<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pembuatan cabang & data yang dibagi antar toko dalam satu grup usaha. */
class BranchService
{
    /**
     * Buat cabang dari toko $from milik $owner. Cabang selalu menempel ke toko pusat
     * (satu tingkat), ikut jenis usaha & masa aktif pusat saat ini.
     */
    public function create(User $owner, Tenant $from, array $data, bool $copyCatalog = false, bool $withStock = false): Tenant
    {
        return DB::transaction(function () use ($owner, $from, $data, $copyCatalog, $withStock) {
            $branch = Tenant::create([
                'name'                 => $data['name'],
                'slug'                 => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
                'owner_user_id'        => $owner->id,
                'parent_id'            => $from->rootId(),
                'business_type'        => \App\Support\BusinessType::of($from),
                'phone'                => ($data['phone'] ?? null) ?: null,
                'address'              => ($data['address'] ?? null) ?: null,
                'latitude'             => $data['latitude'] ?? null,
                'longitude'            => $data['longitude'] ?? null,
                // Ikut masa aktif toko asal, termasuk akhir trial (tanpa ini trial cabang tak pernah habis)
                'subscription_plan'    => $from->subscription_plan,
                'subscription_status'  => $from->subscription_status,
                'trial_ends_at'        => $from->trial_ends_at,
                'subscription_ends_at' => $from->subscription_ends_at,
            ]);

            TenantUser::create(['tenant_id' => $branch->id, 'user_id' => $owner->id, 'role' => 'owner']);

            if ($copyCatalog) {
                $this->copyCatalog($from, $branch, $withStock);
            }

            return $branch;
        });
    }

    /**
     * Usaha baru yang terpisah (bukan cabang): jenis usaha dipilih sendiri, punya
     * cabangnya sendiri. Ikut masa aktif toko asal seperti cabang, lalu berlangganan sendiri.
     *
     * Isi awal: salin katalog dari $copyFrom (tanpa stok), atau kosong.
     */
    public function createBusiness(User $owner, Tenant $from, array $data, ?Tenant $copyFrom = null): Tenant
    {
        return DB::transaction(function () use ($owner, $from, $data, $copyFrom) {
            $tenant = Tenant::create([
                'name'                 => $data['name'],
                'slug'                 => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
                'owner_user_id'        => $owner->id,
                'parent_id'            => null,
                'business_type'        => $data['business_type'],
                'phone'                => ($data['phone'] ?? null) ?: null,
                'address'              => ($data['address'] ?? null) ?: null,
                'latitude'             => $data['latitude'] ?? null,
                'longitude'            => $data['longitude'] ?? null,
                'subscription_plan'    => $from->subscription_plan,
                'subscription_status'  => $from->subscription_status,
                'trial_ends_at'        => $from->trial_ends_at,
                'subscription_ends_at' => $from->subscription_ends_at,
            ]);

            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role' => 'owner']);
            if ($copyFrom) {
                $this->copyCatalog($copyFrom, $tenant, false);
            }

            return $tenant;
        });
    }

    /** Salin kategori, grup pilihan menu, dan barang/menu (stok ikut atau 0). */
    public function copyCatalog(Tenant $from, Tenant $to, bool $withStock): void
    {
        $categoryMap = [];
        foreach (Category::withoutGlobalScopes()->where('tenant_id', $from->id)->get() as $c) {
            $categoryMap[$c->id] = Category::create(['tenant_id' => $to->id, 'name' => $c->name, 'display_mode' => $c->display_mode])->id;
        }

        $groupMap = [];
        foreach (ModifierGroup::withoutGlobalScopes()->with('modifiers')->where('tenant_id', $from->id)->get() as $g) {
            $new = ModifierGroup::create(['tenant_id' => $to->id] + $g->only(['name', 'is_required', 'min_select', 'max_select', 'sort_order']));
            foreach ($g->modifiers as $m) {
                $new->modifiers()->create($m->only(['name', 'price', 'is_active', 'sort_order']));
            }
            $groupMap[$g->id] = $new->id;
        }

        $disk = Storage::disk('public');
        // Hormati batas barang paket cabang (bisa diturunkan admin di halaman Paket)
        $limit = \App\Support\PlanLimits::limit($to, 'products');
        $products = Product::withoutGlobalScopes()->with('modifierGroups')->where('tenant_id', $from->id)
            ->orderByDesc('is_active')->orderBy('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))->get();
        foreach ($products as $p) {
            // Foto disalin (bukan dipakai bersama): mengganti foto di satu toko menghapus file lamanya
            $image = null;
            if ($p->image_path && $disk->exists($p->image_path)) {
                $image = 'products/'.$to->id.'/'.Str::random(20).'.'.pathinfo($p->image_path, PATHINFO_EXTENSION);
                $disk->copy($p->image_path, $image);
            }

            $new = Product::create([
                'tenant_id'   => $to->id,
                'category_id' => $p->category_id ? ($categoryMap[$p->category_id] ?? null) : null,
                'image_path'  => $image,
                'stock'       => $withStock ? $p->stock : 0,
            ] + $p->only(['sku', 'barcode', 'name', 'unit', 'purchase_price', 'selling_price', 'track_stock', 'min_stock', 'has_expiry', 'expiry_date', 'is_active']));

            $attach = $p->modifierGroups->mapWithKeys(fn ($g) => isset($groupMap[$g->id]) ? [$groupMap[$g->id] => ['sort_order' => $g->pivot->sort_order]] : []);
            if ($attach->isNotEmpty()) {
                $new->modifierGroups()->attach($attach->all());
            }
        }
    }

    /**
     * Karyawan (admin toko/kasir) di toko lain dalam grup usaha yang sama,
     * yang belum terdaftar di $tenant. Hanya grup milik pemilik toko ini.
     */
    public function staffFromOtherBranches(Tenant $tenant)
    {
        $groupIds = Tenant::where('owner_user_id', $tenant->owner_user_id)
            ->where(fn ($q) => $q->where('id', $tenant->rootId())->orWhere('parent_id', $tenant->rootId()))
            ->whereKeyNot($tenant->id)->pluck('id');
        $already = TenantUser::where('tenant_id', $tenant->id)->pluck('user_id');

        return TenantUser::with(['user:id,name,email,suspended_at', 'tenant:id,name'])
            ->whereIn('tenant_id', $groupIds)->whereIn('role', ['admin', 'kasir'])
            ->whereNotIn('user_id', $already)
            ->get()->unique('user_id')->values();
    }
}
