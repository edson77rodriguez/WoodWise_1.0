<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Claves UUID en texto, sin claves foráneas: la migración histórica no fue proporcionada.
        // Las rutas siempre resuelven la misión FieldMission real y validan autenticación/rol.
        Schema::create('sigmad_review_sectors', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('mission_uuid', 36);
            $table->string('analysis_uuid', 36);
            $table->string('sector_id', 20);
            $table->char('grid_sha256', 64);
            $table->string('status', 24)->default('in_progress');
            $table->unsignedInteger('review_revision')->default(0);
            $table->char('source_sha256', 64);
            $table->text('inspection_note')->nullable();
            $table->longText('checklist_json')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->string('created_by', 64);
            $table->string('updated_by', 64);
            $table->timestamps();
            $table->unique(['mission_uuid', 'sector_id'], 'sigmad_sec_mission_sector_uq');
            $table->index(['analysis_uuid', 'status'], 'sigmad_sec_analysis_status_idx');
        });

        Schema::create('sigmad_sector_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('mission_uuid', 36);
            $table->string('analysis_uuid', 36);
            $table->string('sector_id', 20);
            $table->string('event_type', 24);
            $table->unsignedInteger('review_revision');
            $table->char('source_sha256', 64);
            $table->char('grid_sha256', 64);
            $table->longText('event_json');
            $table->string('actor_id', 64);
            $table->timestamp('created_at');
            $table->index(['mission_uuid', 'sector_id', 'id'], 'sigmad_evt_sector_idx');
        });

        Schema::create('sigmad_annotation_approvals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('mission_uuid', 36);
            $table->string('analysis_uuid', 36);
            $table->string('annotation_uuid', 120);
            $table->unsignedInteger('review_revision');
            $table->char('source_sha256', 64);
            $table->char('geometry_sha256', 64);
            $table->string('decision', 16);
            $table->string('species_label', 8);
            $table->string('visibility', 8);
            $table->string('boundary_confidence', 8);
            $table->text('note');
            $table->string('actor_id', 64);
            $table->timestamp('created_at');
            $table->index(['mission_uuid', 'review_revision', 'id'], 'sigmad_app_mission_rev_idx');
            $table->index(['mission_uuid', 'annotation_uuid', 'id'], 'sigmad_app_annotation_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sigmad_annotation_approvals');
        Schema::dropIfExists('sigmad_sector_events');
        Schema::dropIfExists('sigmad_review_sectors');
    }
};
