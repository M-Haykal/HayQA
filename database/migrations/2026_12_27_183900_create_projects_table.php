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
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_url', 2048);
            $table->text('login_config')->nullable();
            $table->unsignedSmallInteger('max_pages')->default(50);
            $table->unsignedSmallInteger('max_depth')->default(3);
            $table->unsignedInteger('request_delay_ms')->default(1000);
            $table->boolean('respect_robots_txt')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
