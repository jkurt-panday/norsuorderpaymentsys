<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assessment_forms', function (Blueprint $table): void {
            $table->string('accounting_in_charge', 255)->nullable()->after('status');
            $table->index('accounting_in_charge');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_forms', function (Blueprint $table): void {
            $table->dropIndex(['accounting_in_charge']);
            $table->dropColumn('accounting_in_charge');
        });
    }
};
