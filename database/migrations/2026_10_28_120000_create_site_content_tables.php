<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konten landing page yang dikelola super-admin. Milik situs (bukan milik toko),
 * jadi tidak memakai tenant_id.
 */
return new class extends Migration {
    public function up(): void
    {
        // Pengaturan situs kunci → nilai (hero, statistik, SEO, promo harga)
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 200);
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->nullable();
            $table->string('business', 120)->nullable();   // "Toko Madura, Surabaya"
            $table->text('quote')->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->string('using_since', 40)->nullable();  // "4 bulan pakai"
            // pending = menunggu diisi/ditinjau, approved = tampil (kalau is_active), rejected
            $table->string('status', 20)->default('approved');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            // Undangan: pelanggan mengisi sendiri lewat link /testimoni/{token}
            $table->string('invite_token', 64)->nullable()->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete(); // toko asal (opsional)
            $table->timestamps();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);       // mis. landing.update, faq.delete
            $table->string('subject', 120)->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('site_settings');
    }
};
