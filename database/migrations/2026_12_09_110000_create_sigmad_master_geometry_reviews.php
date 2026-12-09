<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sigmad_master_geometry_review_heads', function(Blueprint $t) {
            $t->bigIncrements('id');
            $t->char('analysis_uuid',36);
            $t->string('annotation_uuid',128);
            $t->char('base_sha256',64);
            $t->unsignedInteger('annotation_revision');
            $t->char('feature_sha256',64);
            $t->string('decision',20); // approved_geometry | revoked
            $t->string('evidence_type',30);
            $t->text('reason');
            $t->unsignedBigInteger('reviewer_id')->nullable();
            $t->timestamps();
            $t->unique(['analysis_uuid','annotation_uuid'], 'smgr_head_once');
            $t->index(['analysis_uuid','decision'], 'smgr_decision_index');
        });
        Schema::create('sigmad_master_geometry_review_events', function(Blueprint $t) {
            $t->bigIncrements('id');
            $t->char('analysis_uuid',36);
            $t->string('annotation_uuid',128);
            $t->char('base_sha256',64);
            $t->unsignedInteger('annotation_revision');
            $t->char('feature_sha256',64);
            $t->string('decision',20);
            $t->string('evidence_type',30);
            $t->text('reason');
            $t->unsignedBigInteger('reviewer_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['analysis_uuid','annotation_uuid','created_at'], 'smgr_event_history');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('sigmad_master_geometry_review_events');
        Schema::dropIfExists('sigmad_master_geometry_review_heads');
    }
};
