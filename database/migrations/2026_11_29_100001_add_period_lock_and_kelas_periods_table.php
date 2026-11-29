<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambahkan flag is_locked (Arsip Read-Only / Tutup Buku) pada academic_periods
        if (Schema::hasTable('academic_periods') && !Schema::hasColumn('academic_periods', 'is_locked')) {
            Schema::table('academic_periods', function (Blueprint $table) {
                $table->boolean('is_locked')->default(false)->after('is_active');
            });
        }

        // 2. Buat tabel kelas_periods untuk menyimpan histori Wali Kelas & Jadwal per periode akademik
        if (!Schema::hasTable('kelas_periods')) {
            Schema::create('kelas_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kelas_id')->constrained('kelases')->cascadeOnDelete();
                $table->foreignId('academic_period_id')->constrained('academic_periods')->restrictOnDelete();
                $table->foreignId('guru_id')->nullable()->constrained('gurus')->nullOnDelete();
                $table->string('jadwal')->nullable();
                $table->timestamps();

                $table->unique(['kelas_id', 'academic_period_id'], 'kelas_periods_kelas_period_unique');
            });
        }

        // 3. Backfill data wali kelas & jadwal yang sudah ada di kelases ke periode akademik aktif
        if (Schema::hasTable('academic_periods') && Schema::hasTable('kelases') && Schema::hasTable('kelas_periods')) {
            $activePeriodId = DB::table('academic_periods')->where('is_active', true)->value('id')
                ?? DB::table('academic_periods')->orderBy('id')->value('id');

            if ($activePeriodId) {
                $kelases = DB::table('kelases')->get(['id', 'guru_id', 'jadwal']);
                foreach ($kelases as $k) {
                    if ($k->guru_id === null && empty($k->jadwal)) {
                        continue;
                    }

                    $exists = DB::table('kelas_periods')
                        ->where('kelas_id', $k->id)
                        ->where('academic_period_id', $activePeriodId)
                        ->exists();

                    if (!$exists) {
                        DB::table('kelas_periods')->insert([
                            'kelas_id'           => $k->id,
                            'academic_period_id' => $activePeriodId,
                            'guru_id'            => $k->guru_id,
                            'jadwal'             => $k->jadwal,
                            'created_at'         => now(),
                            'updated_at'         => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kelas_periods');

        if (Schema::hasTable('academic_periods') && Schema::hasColumn('academic_periods', 'is_locked')) {
            Schema::table('academic_periods', function (Blueprint $table) {
                $table->dropColumn('is_locked');
            });
        }
    }
};
