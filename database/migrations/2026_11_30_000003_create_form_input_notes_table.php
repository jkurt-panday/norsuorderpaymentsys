<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_input_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_input_id')->unique()->constrained('form_inputs')->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->text('source_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_input_notes');
    }
};
