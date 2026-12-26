<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const UPAH = ['basic', 'allow_position', 'allow_meal', 'allow_transport', 'allow_comm', 'allow_other'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('operasional');
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false);
            $t->timestamp('reset_requested_at')->nullable();
        });

        Schema::create('job_types', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('clients', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('code', 10)->unique();
            foreach (['npwp', 'city', 'address', 'contact', 'phone', 'email'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('contract_start')->nullable();
            $t->date('contract_end')->nullable();
            $t->unsignedTinyInteger('payday')->default(28);
            $t->boolean('is_active')->default(true);
            // Aturan hitung tiap perusahaan
            foreach (['cut_izin' => 150000, 'cut_sakit' => 100000, 'cut_sakit_surat' => 0, 'cut_alpa' => 200000, 'cut_cuti' => 0, 'reserve_thr' => 325000, 'reserve_kompensasi' => 325000] as $c => $d) {
                $t->unsignedInteger($c)->default($d);
            }
            $t->unsignedSmallInteger('overtime_divisor')->default(173);
            foreach (['jht_emp' => 2, 'jp_emp' => 1, 'kes_emp' => 1, 'jht_com' => 3.7, 'jp_com' => 2, 'kes_com' => 4, 'jkk_com' => 0.24, 'jkm_com' => 0.3] as $c => $d) {
                $t->decimal($c, 6, 3)->default($d);
            }
            $t->timestamps();
        });

        Schema::create('client_user', function (Blueprint $t) {
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['client_id', 'user_id']);
        });

        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('city')->nullable();
            $t->string('pic')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['client_id', 'name']);
        });

        Schema::create('job_type_location', function (Blueprint $t) {
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_type_id')->constrained()->cascadeOnDelete();
            $t->primary(['location_id', 'job_type_id']);
        });

        Schema::create('rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_type_id')->constrained()->restrictOnDelete();
            $t->string('pay_type', 10)->default('bulanan');
            foreach (self::UPAH as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            $t->timestamps();
            $t->unique(['client_id', 'job_type_id']);
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique();
            $t->string('name')->index();
            $t->string('nik', 20)->nullable()->index();
            $t->string('gender', 1)->nullable();
            $t->string('birth_place')->nullable();
            $t->date('birth_date')->nullable();
            foreach (['phone', 'address', 'village', 'district', 'city'] as $c) {
                $t->string($c)->nullable();
            }
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->foreignId('job_type_id')->constrained()->restrictOnDelete();
            $t->date('join_date');
            $t->date('contract_start')->nullable();
            $t->date('contract_end')->nullable();
            $t->date('leave_date')->nullable();
            $t->string('leave_reason')->nullable();
            $t->string('pay_type', 10)->default('bulanan');
            foreach (self::UPAH as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            foreach (['bank' => 20, 'account_number' => 40, 'account_name' => 100, 'npwp' => 30, 'bpjs_tk' => 30, 'bpjs_kes' => 30] as $c => $l) {
                $t->string($c, $l)->nullable();
            }
            $t->string('ptkp', 5)->default('TK/0');
            $t->boolean('tk_active')->default(true);
            $t->boolean('kes_active')->default(true);
            $t->unsignedInteger('bpjs_base')->nullable();
            $t->timestamps();
        });

        Schema::create('salary_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('effective_date');
            $t->json('pay');
            $t->string('reason')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('proposals', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10); // baru, keluar, pindah
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('job_type_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->date('effective_date');
            $t->string('phone')->nullable();
            $t->text('note')->nullable();
            $t->string('status', 15)->default('menunggu'); // menunggu, dikembalikan, selesai
            $t->text('return_reason')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });

        // Satu baris = gaji satu perusahaan untuk satu bulan, dari absensi sampai dibayar.
        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->date('pay_date')->index();
            $t->string('status', 15)->default('draf'); // draf, terkirim, dihitung, siap, dibayar
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('saved_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('return_reason')->nullable();
            $t->timestamp('calculated_at')->nullable();
            $t->date('paid_date')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('rules')->nullable(); // aturan hitung saat gaji dihitung
            $t->timestamps();
            $t->unique(['client_id', 'year', 'month']);
        });

        Schema::create('payroll_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->foreignId('job_type_id')->constrained()->restrictOnDelete();
            // Absensi
            foreach (['izin', 'sakit', 'sakit_surat', 'alpa', 'cuti'] as $c) {
                $t->decimal($c, 5, 1)->default(0);
            }
            $t->decimal('overtime_hours', 6, 1)->default(0);
            $t->unsignedInteger('overtime_amount')->default(0);
            $t->unsignedTinyInteger('paid_days')->default(30);
            $t->unsignedTinyInteger('month_days')->default(30);
            // Data karyawan saat dihitung
            $t->string('pay_type', 10)->default('bulanan');
            foreach (self::UPAH as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            $t->string('ptkp', 5)->default('TK/0');
            $t->string('bank', 20)->nullable();
            $t->string('account_number', 40)->nullable();
            $t->string('account_name', 100)->nullable();
            // Diisi keuangan
            $t->unsignedInteger('loan')->default(0);
            $t->unsignedInteger('other_cut')->default(0);
            $t->unsignedInteger('addition')->default(0);
            $t->string('note')->nullable();
            // Hasil hitung
            foreach (['wage', 'absence_cut', 'overtime', 'gross', 'jht_emp', 'jp_emp', 'kes_emp', 'jht_com', 'jp_com', 'kes_com', 'jkk_com', 'jkm_com', 'reserve_thr', 'reserve_kompensasi', 'taxable', 'payout_income'] as $c) {
                $t->bigInteger($c)->default(0);
            }
            $t->decimal('ter_rate', 7, 4)->nullable();
            $t->bigInteger('pph21')->default(0);
            $t->bigInteger('net')->default(0);
            $t->json('flags')->nullable();
            $t->timestamps();
            $t->unique(['payroll_id', 'employee_id']);
        });

        Schema::create('evidences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->string('path');
            $t->string('name');
            $t->unsignedInteger('size');
            $t->string('note')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });

        // THR dan kompensasi: dibayar terpisah dari gaji bulanan.
        Schema::create('payouts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 12); // thr, kompensasi
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->date('from_date')->nullable();
            $t->date('to_date');
            $t->date('pay_date')->index();
            $t->string('status', 10)->default('dihitung'); // dihitung, dibayar
            $t->date('paid_date')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('payout_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payout_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->decimal('months', 6, 2);
            $t->unsignedInteger('base');
            $t->unsignedInteger('calculated');
            $t->unsignedInteger('amount');
            $t->string('note')->nullable();
            $t->string('bank', 20)->nullable();
            $t->string('account_number', 40)->nullable();
            $t->string('account_name', 100)->nullable();
            $t->timestamps();
            $t->unique(['payout_id', 'employee_id']);
        });

        // Bukti transfer gaji, THR, atau kompensasi. Wajib ada sebelum ditandai sudah dibayar.
        Schema::create('proofs', function (Blueprint $t) {
            $t->id();
            $t->morphs('payable');
            $t->string('path');
            $t->string('name');
            $t->unsignedInteger('size');
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('menu', 40)->index();
            $t->text('description');
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['activity_logs', 'proofs', 'payout_items', 'payouts', 'evidences', 'payroll_items', 'payrolls', 'proposals', 'salary_changes', 'employees', 'rates', 'job_type_location', 'locations', 'client_user', 'clients', 'job_types'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'is_active', 'must_change_password', 'reset_requested_at']));
    }
};
