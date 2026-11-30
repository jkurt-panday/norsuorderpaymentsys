<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_inputs', 'processed_at')) {
            Schema::table('staff_inputs', function (Blueprint $table): void {
                $table->date('processed_at')->nullable()->after('or_date')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('staff_inputs', 'processed_at')) {
            Schema::table('staff_inputs', function (Blueprint $table): void {
                $table->dropIndex(['processed_at']);
                $table->dropColumn('processed_at');
            });
        }
    }
};
