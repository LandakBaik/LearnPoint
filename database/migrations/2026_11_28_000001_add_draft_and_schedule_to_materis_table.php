<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('materis', function (Blueprint $table) {
            $table->string('file_materi', 255)->nullable()->change();

            if (!Schema::hasColumn('materis', 'tingkatan')) {
                $table->string('tingkatan', 10)->nullable()->after('guru_mapel_id');
            }

            if (!Schema::hasColumn('materis', 'status')) {
                $table->enum('status', ['draft', 'scheduled', 'published'])
                    ->default('published')
                    ->index()
                    ->after('url_youtube');
            }

            if (!Schema::hasColumn('materis', 'published_at')) {
                $table->timestamp('published_at')->nullable()->index()->after('status');
            }

            if (!Schema::hasColumn('materis', 'notifikasi_terkirim')) {
                $table->boolean('notifikasi_terkirim')->default(false)->after('published_at');
            }
        });

        // Data materi lama yang sudah ada dianggap telah terbit dan notifikasinya sudah terkirim
        DB::table('materis')
            ->where('status', 'published')
            ->whereNull('published_at')
            ->update([
                'published_at' => DB::raw('created_at'),
                'notifikasi_terkirim' => true,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('materis', function (Blueprint $table) {
            $columnsToDrop = [];
            foreach (['tingkatan', 'status', 'published_at', 'notifikasi_terkirim'] as $col) {
                if (Schema::hasColumn('materis', $col)) {
                    $columnsToDrop[] = $col;
                }
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
