<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wali_murids', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('nomor_hp', 20)->nullable()->unique();
            $table->timestamps();
        });

        Schema::table('siswas', function (Blueprint $table) {
            $table->foreignId('wali_murid_id')->nullable()->after('agama')->constrained('wali_murids')->restrictOnDelete();
            $table->string('email_google')->nullable()->unique()->after('wali_murid_id');
            $table->timestamp('email_google_verified_at')->nullable()->after('email_google');
        });

        // Pindahkan data lama; nomor yang sama akan menjadi satu wali murid.
        DB::table('siswas')->orderBy('id')->each(function (object $siswa): void {
            $phone = preg_replace('/\D+/', '', (string) $siswa->nohp_wali);
            if ($phone === '') {
                throw new RuntimeException("Siswa ID {$siswa->id} tidak memiliki nomor wali yang valid.");
            }
            $wali = DB::table('wali_murids')->where('nomor_hp', $phone)->first();
            $waliId = $wali?->id ?? DB::table('wali_murids')->insertGetId([
                'nama' => trim((string) $siswa->wali_murid) ?: 'Wali Murid',
                'nomor_hp' => $phone,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('siswas')->where('id', $siswa->id)->update(['wali_murid_id' => $waliId]);
        });

        Schema::table('siswas', function (Blueprint $table) {
            $table->foreignId('wali_murid_id')->nullable(false)->change();
            $table->dropColumn(['wali_murid', 'nohp_wali']);
        });
    }

    public function down(): void
    {
        Schema::table('siswas', function (Blueprint $table) {
            $table->string('wali_murid', 100)->nullable();
            $table->string('nohp_wali', 20)->nullable();
        });
        DB::table('siswas')->orderBy('id')->each(function (object $siswa): void {
            $wali = DB::table('wali_murids')->where('id', $siswa->wali_murid_id)->first();
            DB::table('siswas')->where('id', $siswa->id)->update(['wali_murid' => $wali?->nama, 'nohp_wali' => $wali?->nomor_hp]);
        });
        Schema::table('siswas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wali_murid_id');
            $table->dropUnique(['email_google']);
            $table->dropColumn(['email_google', 'email_google_verified_at']);
        });
        Schema::dropIfExists('wali_murids');
    }
};
