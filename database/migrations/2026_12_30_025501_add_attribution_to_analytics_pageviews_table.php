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
        Schema::table('analytics_pageviews', function (Blueprint $table) {
            $table->string('attribution_source', 64)->nullable();
            $table->string('attribution_medium', 64)->nullable();
            $table->string('attribution_campaign', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('analytics_pageviews', function (Blueprint $table) {
            $table->dropColumn(['attribution_source', 'attribution_medium', 'attribution_campaign']);
        });
    }
};
