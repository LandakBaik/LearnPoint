<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityPengampuKelasJunctionTest extends TestCase
{
    use RefreshDatabase;

    public function test_quiz_and_ujian_target_junction_tables_are_available(): void
    {
        $this->assertTrue(Schema::hasTable('quiz_pengampu_kelas'));
        $this->assertTrue(Schema::hasTable('ujian_pengampu_kelas'));

        foreach (['quiz_id', 'pengampu_kelas_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('quiz_pengampu_kelas', $column));
        }

        foreach (['ujian_id', 'pengampu_kelas_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('ujian_pengampu_kelas', $column));
        }
    }
}
