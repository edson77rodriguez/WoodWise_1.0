<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('analysis_jobs', function (Blueprint $table) {
            $table->string('forest_vision_remote_job_id', 128)->nullable()->unique('analysis_jobs_fv_remote_unique');
        });
    }

    public function down(): void
    {
        Schema::table('analysis_jobs', function (Blueprint $table) {
            $table->dropUnique('analysis_jobs_fv_remote_unique');
            $table->dropColumn('forest_vision_remote_job_id');
        });
    }
};
