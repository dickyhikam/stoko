<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Iklan sendiri (house ads) yang tampil di toko Paket Gratis. Dikelola Super Admin. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->string('advertiser', 80);
            $table->string('title', 80);
            $table->string('body', 160)->nullable();
            $table->string('cta', 30)->default('Lihat');
            $table->string('url', 500);
            $table->string('image_path')->nullable();
            $table->json('placements');                     // dashboard, reports, more
            $table->string('audience', 10)->default('all'); // all | retail | fnb
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('weight')->default(1);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads');
    }
};
