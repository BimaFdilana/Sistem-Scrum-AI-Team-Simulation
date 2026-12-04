<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengaturan Laporan Sprint Review: identitas dokumen dan penandatangan
     * per project, catatan review per sprint.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('report_settings')->nullable();
        });
        Schema::table('sprints', function (Blueprint $table) {
            $table->json('review_report')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('report_settings');
        });
        Schema::table('sprints', function (Blueprint $table) {
            $table->dropColumn('review_report');
        });
    }
};
