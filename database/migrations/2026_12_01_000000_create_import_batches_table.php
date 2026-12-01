<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('operation', 20);
            $table->string('status', 20)->index();
            $table->string('clean_data_path');
            $table->string('responses_path')->nullable();
            $table->json('selected_references')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('duplicates')->default(0);
            $table->unsignedInteger('unmatched')->default(0);
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->json('failure_metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['actor_id', 'status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
