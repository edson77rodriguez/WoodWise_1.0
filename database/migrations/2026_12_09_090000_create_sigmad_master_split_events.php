<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sigmad_master_split_events', function(Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('split_uuid')->unique();
            $table->char('analysis_uuid',36);
            $table->string('parent_annotation_uuid',128);
            $table->string('first_child_uuid',128);
            $table->string('second_child_uuid',128);
            $table->unsignedInteger('parent_revision_before');
            $table->unsignedInteger('parent_revision_after');
            $table->char('base_sha256',64);
            $table->json('cut_native');
            $table->decimal('parent_area_m2',14,4);
            $table->decimal('first_child_area_m2',14,4);
            $table->decimal('second_child_area_m2',14,4);
            $table->text('reason');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['analysis_uuid','parent_annotation_uuid'],'sma_split_parent_once');
            $table->index(['analysis_uuid','created_at'],'sma_split_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sigmad_master_split_events');
    }
};
