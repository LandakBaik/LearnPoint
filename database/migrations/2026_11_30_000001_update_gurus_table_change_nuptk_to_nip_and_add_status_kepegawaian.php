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
        Schema::table('gurus', function (Blueprint $table) {
            if (Schema::hasColumn('gurus', 'nuptk') && !Schema::hasColumn('gurus', 'nip')) {
                $table->renameColumn('nuptk', 'nip');
            }
        });

        Schema::table('gurus', function (Blueprint $table) {
            $table->string('nip', 20)->nullable()->change();
            if (!Schema::hasColumn('gurus', 'status_kepegawaian')) {
                $table->string('status_kepegawaian', 20)->default('pegawai_tetap')->after('nip');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gurus', function (Blueprint $table) {
            if (Schema::hasColumn('gurus', 'status_kepegawaian')) {
                $table->dropColumn('status_kepegawaian');
            }
        });

        Schema::table('gurus', function (Blueprint $table) {
            if (Schema::hasColumn('gurus', 'nip') && !Schema::hasColumn('gurus', 'nuptk')) {
                $table->renameColumn('nip', 'nuptk');
            }
        });

        Schema::table('gurus', function (Blueprint $table) {
            $table->string('nuptk', 20)->nullable(false)->change();
        });
    }
};
