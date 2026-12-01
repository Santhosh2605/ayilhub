<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A plain UNIQUE on projects.code also covers soft-deleted rows, so deleting
 * a project reserved its code forever — the code could never be reused, and
 * a restore could never collide. Scoping uniqueness to live rows frees codes
 * when a project is recycled, and makes the collision real, which is why the
 * recycle bin checks for it before restoring.
 *
 * Partial indexes are supported by both PostgreSQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique('projects_code_unique');
        });

        DB::statement('CREATE UNIQUE INDEX projects_code_active_unique ON projects (code) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS projects_code_active_unique');

        Schema::table('projects', function (Blueprint $table) {
            $table->unique('code', 'projects_code_unique');
        });
    }
};
