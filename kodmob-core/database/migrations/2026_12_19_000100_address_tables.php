<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adresler (1.7, Modules\Addresses): sitenin hazır veriye eklediği mahalle ve cadde / sokaklar. Hazır veri (il,
 * ilçe, mahalle) veritabanında değil, çatının dosyasında. Mahalle ve sokak adla bağlanır (kayıtlar adı tutar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('address_neighborhoods', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('district_id');
            $table->string('name', 150);
            $table->dateTime('created_at');
            $table->unique(['district_id', 'name']);
        });

        Schema::create('address_streets', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('district_id');
            $table->string('neighborhood', 150);
            $table->string('name', 150);
            $table->dateTime('created_at');
            $table->unique(['district_id', 'neighborhood', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('address_streets');
        Schema::dropIfExists('address_neighborhoods');
    }
};
