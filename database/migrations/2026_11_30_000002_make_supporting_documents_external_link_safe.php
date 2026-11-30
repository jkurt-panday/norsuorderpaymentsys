<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supporting_documents', function (Blueprint $table): void {
            $table->string('stored_filename', 255)->nullable()->change();
            $table->string('file_url', 500)->nullable()->change();
            $table->string('mime_type', 100)->nullable()->change();
            $table->string('file_extension', 10)->nullable()->change();
            $table->unsignedBigInteger('file_size')->nullable()->change();
            $table->timestamp('uploaded_at')->nullable()->change();
            if (! Schema::hasColumn('supporting_documents', 'external_url')) {
                $table->string('external_url', 1000)->nullable()->after('file_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('supporting_documents', function (Blueprint $table): void {
            if (Schema::hasColumn('supporting_documents', 'external_url')) {
                $table->dropColumn('external_url');
            }
        });
    }
};
