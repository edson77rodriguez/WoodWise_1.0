<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('sigmad_b08_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained('analysis_jobs')->restrictOnDelete();
            $t->char('execution_key',64)->unique();
            $t->string('mode',32);
            $t->char('manifest_sha256',64);
            $t->text('authorization')->nullable();
            $t->string('source',40);
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->string('status',16)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('available_at');
            $t->timestamp('lease_until')->nullable();
            $t->char('claim_token',36)->nullable();
            $t->string('last_error',100)->nullable();
            $t->timestamps();
            $t->index(['status','available_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('sigmad_b08_requests'); }
};
