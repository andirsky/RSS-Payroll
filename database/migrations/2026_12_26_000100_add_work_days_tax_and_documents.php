<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $t) {
            $t->unsignedTinyInteger('work_days')->nullable(); // kosong = absensi lama, dihitung per hari kalender
        });
        Schema::table('payroll_items', function (Blueprint $t) {
            $t->boolean('days_manual')->default(false); // hari kerja orang ini diisi sendiri, tidak mengikuti perusahaan
            $t->boolean('tax_active')->default(true);
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->boolean('tax_active')->default(true);
            $t->string('doc_path')->nullable();
            $t->string('doc_name', 150)->nullable();
            $t->unsignedInteger('doc_size')->nullable();
        });
        DB::table('payroll_items')->where('pay_type', 'harian')->where('paid_days', '>', 0)->update(['days_manual' => true]);
    }

    public function down(): void
    {
        Schema::table('payrolls', fn (Blueprint $t) => $t->dropColumn('work_days'));
        Schema::table('payroll_items', fn (Blueprint $t) => $t->dropColumn(['days_manual', 'tax_active']));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['tax_active', 'doc_path', 'doc_name', 'doc_size']));
    }
};
