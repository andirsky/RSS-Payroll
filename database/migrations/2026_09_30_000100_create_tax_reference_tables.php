<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Status PTKP (TK/0, K/1, ...) beserta nilai setahun dan kategori TER-nya.
        Schema::create('ptkp_rates', function (Blueprint $table) {
            $table->id();
            $table->string('status', 10)->unique();
            $table->decimal('amount', 15, 2);
            $table->string('ter_category', 1); // A, B, C
            $table->timestamps();
        });

        // Tarif Efektif Rata-rata bulanan (PP 58/2023). max_income null = tak terbatas.
        Schema::create('ter_rates', function (Blueprint $table) {
            $table->id();
            $table->string('category', 1);
            $table->decimal('min_income', 15, 2);
            $table->decimal('max_income', 15, 2)->nullable();
            $table->decimal('rate', 7, 4); // persen, mis. 0.2500 = 0,25%
            $table->timestamps();
            $table->index(['category', 'min_income']);
        });

        // Tarif progresif Pasal 17 untuk perhitungan masa terakhir (Desember).
        Schema::create('tax_brackets', function (Blueprint $table) {
            $table->id();
            $table->decimal('min_income', 17, 2);
            $table->decimal('max_income', 17, 2)->nullable();
            $table->decimal('rate', 7, 4); // persen
            $table->timestamps();
        });

        // Pengaturan umum yang bisa direvisi tanpa mengubah program.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->string('label');
            $table->string('group')->default('umum');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('tax_brackets');
        Schema::dropIfExists('ter_rates');
        Schema::dropIfExists('ptkp_rates');
    }
};
