<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('field_observation_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_observation_id')->constrained('field_observations')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->json('effective_payload');
            $table->string('status', 20);
            $table->string('location_source', 32)->nullable();
            $table->string('reason', 2000);
            $table->timestamp('created_at');
            $table->index(['field_observation_id','id']);
        });
    }
    public function down(): void { Schema::dropIfExists('field_observation_corrections'); }
};
