<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('community_user', function (Blueprint $table) {
            $table->decimal('total_monthly', 10, 2)->default(0)->after('joined_at');
            $table->decimal('total_donations', 10, 2)->default(0)->after('total_monthly');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('community_user', function (Blueprint $table) {
            $table->dropColumn(['total_monthly', 'total_donations']);
        });
    }
};
