<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the class-target junctions for quizzes and exams.
     *
     * The existing `pengampu_kelas_id` columns are deliberately retained in
     * this migration. They are still used by the current application flow;
     * keeping them lets existing records and screens continue to work while
     * new flows can target multiple classes through the junction tables.
     */
    public function up(): void
    {
        Schema::create('quiz_pengampu_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')
                ->constrained('quizzes')
                ->cascadeOnDelete();
            $table->foreignId('pengampu_kelas_id')
                ->constrained('pengampu_kelas')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['quiz_id', 'pengampu_kelas_id']);
        });

        Schema::create('ujian_pengampu_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ujian_id')
                ->constrained('ujians')
                ->cascadeOnDelete();
            $table->foreignId('pengampu_kelas_id')
                ->constrained('pengampu_kelas')
                ->cascadeOnDelete();
            // Konfigurasi yang dapat berbeda antar kelas dalam satu ujian.
            $table->unsignedSmallInteger('sesi')->default(1);
            $table->string('token', 50)->nullable();
            $table->string('unlock_code', 50)->nullable();
            $table->dateTime('waktu_mulai_sesi')->nullable();
            $table->timestamps();

            $table->unique(['ujian_id', 'pengampu_kelas_id']);
        });

        // Preserve all existing single-class assignments as pivot records.
        DB::table('quizzes')
            ->whereNotNull('pengampu_kelas_id')
            ->orderBy('id')
            ->each(function (object $quiz): void {
                DB::table('quiz_pengampu_kelas')->updateOrInsert(
                    [
                        'quiz_id' => $quiz->id,
                        'pengampu_kelas_id' => $quiz->pengampu_kelas_id,
                    ],
                    [
                        'created_at' => $quiz->created_at ?? now(),
                        'updated_at' => $quiz->updated_at ?? now(),
                    ]
                );
            });

        DB::table('ujians')
            ->whereNotNull('pengampu_kelas_id')
            ->orderBy('id')
            ->each(function (object $ujian): void {
                DB::table('ujian_pengampu_kelas')->updateOrInsert(
                    [
                        'ujian_id' => $ujian->id,
                        'pengampu_kelas_id' => $ujian->pengampu_kelas_id,
                    ],
                    [
                        'created_at' => $ujian->created_at ?? now(),
                        'updated_at' => $ujian->updated_at ?? now(),
                        'sesi' => $ujian->sesi ?? 1,
                        'token' => $ujian->token,
                        'unlock_code' => $ujian->unlock_code,
                        'waktu_mulai_sesi' => $ujian->waktu_mulai_sesi,
                    ]
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('ujian_pengampu_kelas');
        Schema::dropIfExists('quiz_pengampu_kelas');
    }
};
