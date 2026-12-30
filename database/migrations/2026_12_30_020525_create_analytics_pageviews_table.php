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
        Schema::create('analytics_pageviews', function (Blueprint $table) {
            $table->id();
            $table->string('site');
            $table->text('path');
            $table->string('referrer')->nullable();
            $table->char('visitor_hash', 64);
            $table->date('visit_date');
            $table->timestamp('created_at');
            $table->index(['site', 'visit_date']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_pageviews');
    }
};
