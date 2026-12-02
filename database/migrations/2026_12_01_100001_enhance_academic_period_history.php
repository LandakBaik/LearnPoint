<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambahkan jejak periode kelulusan pada tabel siswas agar histori & rollback periode akurat
        if (Schema::hasTable('siswas') && !Schema::hasColumn('siswas', 'graduated_at_period_id')) {
            Schema::table('siswas', function (Blueprint $table) {
                $table->foreignId('graduated_at_period_id')
                    ->nullable()
                    ->after('status')
                    ->constrained('academic_periods')
                    ->nullOnDelete();
            });
        }

        // 2. Buat tabel guru_mapel_periods untuk menyimpan histori Foto Jadwal Mengajar Guru per periode akademik
        if (!Schema::hasTable('guru_mapel_periods')) {
            Schema::create('guru_mapel_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('guru_mapel_id')->constrained('guru_mapels')->cascadeOnDelete();
                $table->foreignId('academic_period_id')->constrained('academic_periods')->restrictOnDelete();
                $table->string('jadwal')->nullable();
                $table->timestamps();

                $table->unique(['guru_mapel_id', 'academic_period_id'], 'guru_mapel_periods_gm_period_unique');
            });
        }

        // 3. Backfill foto jadwal guru yang sudah ada di guru_mapels ke periode akademik aktif
        if (Schema::hasTable('academic_periods') && Schema::hasTable('guru_mapels') && Schema::hasTable('guru_mapel_periods')) {
            $activePeriodId = DB::table('academic_periods')->where('is_active', true)->value('id')
                ?? DB::table('academic_periods')->orderBy('id')->value('id');

            if ($activePeriodId) {
                $guruMapels = DB::table('guru_mapels')
                    ->whereNotNull('jadwal')
                    ->where('jadwal', '!=', '')
                    ->get(['id', 'jadwal']);

                foreach ($guruMapels as $gm) {
                    $exists = DB::table('guru_mapel_periods')
                        ->where('guru_mapel_id', $gm->id)
                        ->where('academic_period_id', $activePeriodId)
                        ->exists();

                    if (!$exists) {
                        DB::table('guru_mapel_periods')->insert([
                            'guru_mapel_id'      => $gm->id,
                            'academic_period_id' => $activePeriodId,
                            'jadwal'             => $gm->jadwal,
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
        Schema::dropIfExists('guru_mapel_periods');

        if (Schema::hasTable('siswas') && Schema::hasColumn('siswas', 'graduated_at_period_id')) {
            Schema::table('siswas', function (Blueprint $table) {
                $table->dropConstrainedForeignId('graduated_at_period_id');
            });
        }
    }
};
