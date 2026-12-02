<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Pastikan seluruh baris siswas memiliki nilai angkatan valid sebelum diubah ke NOT NULL
        if (Schema::hasTable('siswas') && Schema::hasColumn('siswas', 'angkatan')) {
            $defaultAngkatan = (int) now()->format('Y');
            if (Schema::hasTable('academic_periods')) {
                $activeTa = DB::table('academic_periods')->where('is_active', true)->value('tahun_ajaran')
                    ?? DB::table('academic_periods')->orderByDesc('tahun_ajaran')->value('tahun_ajaran');
                if ($activeTa && preg_match('/^(\d{4})/', (string) $activeTa, $m)) {
                    $defaultAngkatan = (int) $m[1];
                }
            }
            $defaultAngkatan = max(1901, min(2155, $defaultAngkatan));

            DB::table('siswas')
                ->where(function ($q) {
                    $q->whereNull('angkatan')
                        ->orWhere('angkatan', '<', 1901)
                        ->orWhere('angkatan', '>', 2155);
                })
                ->update(['angkatan' => $defaultAngkatan]);

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `siswas` MODIFY `angkatan` YEAR NOT NULL');
            } else {
                Schema::table('siswas', function (Blueprint $table) {
                    $table->year('angkatan')->nullable(false)->change();
                });
            }
        }

        // 2. Pastikan seluruh baris wali_murids memiliki nomor_hp unik & valid sebelum diubah ke NOT NULL
        if (Schema::hasTable('wali_murids') && Schema::hasColumn('wali_murids', 'nomor_hp')) {
            $emptyWalis = DB::table('wali_murids')
                ->where(function ($q) {
                    $q->whereNull('nomor_hp')->orWhere('nomor_hp', '');
                })
                ->orderBy('id')
                ->get(['id']);

            foreach ($emptyWalis as $wali) {
                $linkedNis = Schema::hasTable('siswas') && Schema::hasColumn('siswas', 'wali_murid_id')
                    ? DB::table('siswas')->where('wali_murid_id', $wali->id)->value('nis')
                    : null;

                $digits = preg_replace('/\D+/', '', (string) ($linkedNis ?? ''));
                $candidate = $digits !== ''
                    ? '081234' . str_pad(substr($digits, -6), 6, '0', STR_PAD_LEFT)
                    : '089999' . str_pad((string) $wali->id, 6, '0', STR_PAD_LEFT);

                $seq = 1;
                while (DB::table('wali_murids')->where('nomor_hp', $candidate)->exists()) {
                    $candidate = '0899' . str_pad((string) (($wali->id * 100) + $seq), 8, '0', STR_PAD_LEFT);
                    $seq++;
                }

                DB::table('wali_murids')
                    ->where('id', $wali->id)
                    ->update(['nomor_hp' => $candidate]);
            }

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `wali_murids` MODIFY `nomor_hp` VARCHAR(20) NOT NULL');
            } else {
                Schema::table('wali_murids', function (Blueprint $table) {
                    $table->string('nomor_hp', 20)->nullable(false)->change();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('wali_murids') && Schema::hasColumn('wali_murids', 'nomor_hp')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `wali_murids` MODIFY `nomor_hp` VARCHAR(20) NULL');
            } else {
                Schema::table('wali_murids', function (Blueprint $table) {
                    $table->string('nomor_hp', 20)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('siswas') && Schema::hasColumn('siswas', 'angkatan')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `siswas` MODIFY `angkatan` YEAR NULL');
            } else {
                Schema::table('siswas', function (Blueprint $table) {
                    $table->year('angkatan')->nullable()->change();
                });
            }
        }
    }
};
