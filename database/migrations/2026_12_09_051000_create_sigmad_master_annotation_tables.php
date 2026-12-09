<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sigmad_master_annotation_heads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('analysis_uuid', 36);
            $table->string('annotation_uuid', 128);
            $table->unsignedInteger('revision_no');
            $table->char('base_sha256', 64);
            $table->longText('feature_json');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['analysis_uuid', 'annotation_uuid'], 'sma_heads_identity_unique');
            $table->index(['analysis_uuid', 'updated_at'], 'sma_heads_analysis_updated');
        });

        Schema::create('sigmad_master_annotation_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('analysis_uuid', 36);
            $table->string('annotation_uuid', 128);
            $table->unsignedInteger('revision_no');
            $table->char('base_sha256', 64);
            $table->longText('feature_json');
            $table->string('operation', 32);
            $table->text('reason');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['analysis_uuid', 'annotation_uuid', 'revision_no'], 'sma_versions_identity_unique');
            $table->index(['analysis_uuid', 'annotation_uuid', 'created_at'], 'sma_versions_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sigmad_master_annotation_versions');
        Schema::dropIfExists('sigmad_master_annotation_heads');
    }
};
