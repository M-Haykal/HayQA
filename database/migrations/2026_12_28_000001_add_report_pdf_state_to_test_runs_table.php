<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_runs', function (Blueprint $table): void {
            $table->string('report_pdf_status', 20)->default('none')->after('summary');
            $table->string('report_pdf_path')->nullable()->after('report_pdf_status');
        });
    }

    public function down(): void
    {
        Schema::table('test_runs', function (Blueprint $table): void {
            $table->dropColumn(['report_pdf_status', 'report_pdf_path']);
        });
    }
};
