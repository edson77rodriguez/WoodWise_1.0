<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('field_mission_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('field_mission_id')->unique()->constrained('field_missions')->restrictOnDelete();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        // Removing this table would remove the mission security boundary.
        if (\Illuminate\Support\Facades\DB::table('field_mission_assignments')->exists()) {
            throw new \RuntimeException('No reviertas esta migración mientras existan brigadas asignadas.');
        }
        Schema::dropIfExists('field_mission_assignments');
    }
};
