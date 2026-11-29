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
        // 1. Buat tabel junction materi_pengampu_kelas
        if (!Schema::hasTable('materi_pengampu_kelas')) {
            Schema::create('materi_pengampu_kelas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('materi_id')
                    ->constrained('materis')
                    ->cascadeOnDelete();
                $table->foreignId('pengampu_kelas_id')
                    ->constrained('pengampu_kelas')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['materi_id', 'pengampu_kelas_id']);
            });
        }

        // 2. Tambahkan kolom guru_id dan guru_mapel_id pada tabel materis
        Schema::table('materis', function (Blueprint $table) {
            if (!Schema::hasColumn('materis', 'guru_id')) {
                $table->foreignId('guru_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('gurus')
                    ->cascadeOnDelete();
            }
            if (!Schema::hasColumn('materis', 'guru_mapel_id')) {
                $table->foreignId('guru_mapel_id')
                    ->nullable()
                    ->after('guru_id')
                    ->constrained('guru_mapels')
                    ->nullOnDelete();
            }
        });

        // 3. Migrasikan & konsolidasikan data lama (berbasis id_grub_materi / pengampu_kelas_id)
        if (Schema::hasColumn('materis', 'pengampu_kelas_id')) {
            $oldRows = DB::table('materis')
                ->leftJoin('pengampu_kelas', 'materis.pengampu_kelas_id', '=', 'pengampu_kelas.id')
                ->leftJoin('guru_mapels', 'pengampu_kelas.guru_mapel_id', '=', 'guru_mapels.id')
                ->select(
                    'materis.*',
                    'pengampu_kelas.guru_mapel_id as pk_guru_mapel_id',
                    'guru_mapels.guru_id as gm_guru_id'
                )
                ->orderBy('materis.id')
                ->get();

            $grouped = $oldRows->groupBy(function ($row) {
                return !empty($row->id_grub_materi) ? (string) $row->id_grub_materi : ('single-' . $row->id);
            });

            foreach ($grouped as $items) {
                $primary = $items->first();
                $primaryId = $primary->id;

                DB::table('materis')
                    ->where('id', $primaryId)
                    ->update([
                        'guru_id'       => $primary->gm_guru_id,
                        'guru_mapel_id' => $primary->pk_guru_mapel_id,
                    ]);

                foreach ($items as $item) {
                    if ($item->pengampu_kelas_id) {
                        DB::table('materi_pengampu_kelas')->updateOrInsert(
                            [
                                'materi_id'         => $primaryId,
                                'pengampu_kelas_id' => $item->pengampu_kelas_id,
                            ],
                            [
                                'created_at' => $item->created_at ?? now(),
                                'updated_at' => $item->updated_at ?? now(),
                            ]
                        );
                    }
                }

                $duplicateIds = $items->pluck('id')
                    ->filter(fn ($id) => (int) $id !== (int) $primaryId)
                    ->values()
                    ->all();

                if (!empty($duplicateIds)) {
                    DB::table('materis')->whereIn('id', $duplicateIds)->delete();
                }
            }

            // 4. Hapus kolom pengampu_kelas_id dan id_grub_materi dari tabel materis
            if (Schema::hasColumn('materis', 'id_grub_materi')) {
                try {
                    Schema::table('materis', function (Blueprint $table) {
                        $table->dropIndex(['id_grub_materi']);
                    });
                } catch (\Throwable $e) {
                    // Abaikan jika index tidak ada
                }

                Schema::table('materis', function (Blueprint $table) {
                    $table->dropColumn('id_grub_materi');
                });
            }

            try {
                Schema::table('materis', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('pengampu_kelas_id');
                });
            } catch (\Throwable $e) {
                Schema::table('materis', function (Blueprint $table) {
                    $table->dropColumn('pengampu_kelas_id');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('materis', function (Blueprint $table) {
            if (!Schema::hasColumn('materis', 'pengampu_kelas_id')) {
                $table->foreignId('pengampu_kelas_id')
                    ->nullable()
                    ->constrained('pengampu_kelas')
                    ->cascadeOnDelete();
            }
            if (!Schema::hasColumn('materis', 'id_grub_materi')) {
                $table->uuid('id_grub_materi')->nullable()->index();
            }
        });

        Schema::dropIfExists('materi_pengampu_kelas');

        Schema::table('materis', function (Blueprint $table) {
            if (Schema::hasColumn('materis', 'guru_mapel_id')) {
                try {
                    $table->dropConstrainedForeignId('guru_mapel_id');
                } catch (\Throwable $e) {
                    $table->dropColumn('guru_mapel_id');
                }
            }
            if (Schema::hasColumn('materis', 'guru_id')) {
                try {
                    $table->dropConstrainedForeignId('guru_id');
                } catch (\Throwable $e) {
                    $table->dropColumn('guru_id');
                }
            }
        });
    }
};
