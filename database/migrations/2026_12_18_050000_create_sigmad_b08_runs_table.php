<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sigmad_b08_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_job_id')->constrained('analysis_jobs')->restrictOnDelete();
            $table->char('execution_key', 64)->unique();
            $table->string('mode', 32);
            $table->char('manifest_sha256', 64);
            $table->char('model_sha256', 64);
            $table->string('adapter_version', 40);
            $table->string('model_id', 128);
            $table->unsignedInteger('n_candidates');
            $table->unsignedInteger('n_strict');
            $table->unsignedInteger('n_conditional');
            $table->text('authorization')->nullable();
            $table->string('authorization_source', 64)->nullable();
            $table->longText('response_json');
            $table->char('response_sha256', 64);
            $table->timestamp('created_at');
            $table->index(['analysis_job_id', 'mode']);
        });
    }
    public function down(): void
    {
        // Explicit rollback destroys B08 results, never B07 rows. Export first.
        Schema::dropIfExists('sigmad_b08_runs');
    }
};
