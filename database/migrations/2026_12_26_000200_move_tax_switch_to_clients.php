<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PPh 21 dinyalakan atau dimatikan sekali untuk satu perusahaan, bukan per karyawan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', fn (Blueprint $t) => $t->boolean('tax_active')->default(true));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('tax_active'));
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->boolean('tax_active')->default(true));
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn('tax_active'));
    }
};
