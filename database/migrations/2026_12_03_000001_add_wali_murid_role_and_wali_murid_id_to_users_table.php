<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN role ENUM('siswa', 'guru', 'operator', 'kepala_sekolah', 'wali_murid') NOT NULL DEFAULT 'siswa'"
            );
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 30)->default('siswa')->change();
            });
        }

        if (! Schema::hasColumn('users', 'wali_murid_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('wali_murid_id')
                    ->nullable()
                    ->unique()
                    ->after('siswa_id')
                    ->constrained('wali_murids')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'wali_murid_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['wali_murid_id']);
                $table->dropUnique(['wali_murid_id']);
                $table->dropColumn('wali_murid_id');
            });
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::table('users')->where('role', 'wali_murid')->delete();
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN role ENUM('siswa', 'guru', 'operator', 'kepala_sekolah') NOT NULL DEFAULT 'siswa'"
            );
        }
    }
};
