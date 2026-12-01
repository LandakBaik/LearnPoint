<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $hasWaliMurid = Schema::hasColumn('siswas', 'wali_murid');
        $hasNohpWali = Schema::hasColumn('siswas', 'nohp_wali');

        Schema::table('siswas', function (Blueprint $table) use ($hasWaliMurid, $hasNohpWali) {
            $table->date('tanggal_lahir')->nullable()->change();
            $table->text('alamat')->nullable()->change();

            if ($hasWaliMurid) {
                $table->string('wali_murid', 100)->nullable()->change();
            }
            if ($hasNohpWali) {
                $table->string('nohp_wali', 20)->nullable()->change();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasWaliMurid = Schema::hasColumn('siswas', 'wali_murid');
        $hasNohpWali = Schema::hasColumn('siswas', 'nohp_wali');

        Schema::table('siswas', function (Blueprint $table) use ($hasWaliMurid, $hasNohpWali) {
            $table->date('tanggal_lahir')->nullable(false)->change();
            $table->text('alamat')->nullable(false)->change();

            if ($hasWaliMurid) {
                $table->string('wali_murid', 100)->nullable(false)->change();
            }
            if ($hasNohpWali) {
                $table->string('nohp_wali', 20)->nullable(false)->change();
            }
        });
    }
};
