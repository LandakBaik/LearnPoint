
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tugases', function (Blueprint $table) {
            // Status tugas
            $table->string('status', 20)
                ->default('published')
                ->after('tipe');

            // Draft boleh belum memiliki deadline
            $table->dateTime('deadline')->nullable()->change();

            // Draft boleh belum memiliki kelas
            $table->unsignedBigInteger('pengampu_kelas_id')
                ->nullable()
                ->change();

            // Kolom ini dipakai oleh form Tambah Tugas,
            // tetapi belum terlihat pada struktur tabel yang kamu kirim.
            $table->dateTime('waktu_mulai')
                ->nullable()
                ->after('deadline');
        });
    }

    public function down(): void
    {
        Schema::table('tugases', function (Blueprint $table) {
            $table->dropColumn('status');
            $table->dropColumn('waktu_mulai');

            $table->dateTime('deadline')->nullable(false)->change();

            $table->unsignedBigInteger('pengampu_kelas_id')
                ->nullable(false)
                ->change();
        });
    }
};
