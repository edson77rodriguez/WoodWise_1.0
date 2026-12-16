<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('sigmad_v4_runs', function(Blueprint $t) {
            $t->id(); $t->char('request_id',32)->unique();
            $t->foreignId('mosaic_id')->constrained('mosaics')->restrictOnDelete();
            $t->unsignedBigInteger('actor_id');
            $t->char('source_sha256',64); $t->json('payload');
            $t->string('state',40)->default('LOCAL_CREATED'); $t->json('snapshot')->nullable();
            $t->timestamps(); $t->index(['mosaic_id','state']);
        });
    }
    public function down(): void { Schema::dropIfExists('sigmad_v4_runs'); }
};
