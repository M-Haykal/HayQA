<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->text('explanation')->nullable();
            $table->text('suggested_fix')->nullable();
            $table->text('expected')->nullable();
            $table->text('actual')->nullable();
            $table->enum('severity', ['low', 'medium', 'high'])->default('medium');
            $table->json('detail')->nullable()->change();
        });

        DB::table('issues')->orderBy('id')->chunkById(500, function ($issues): void {
            foreach ($issues as $issue) {
                DB::table('issues')->where('id', $issue->id)->update([
                    'title' => match ($issue->type) {
                        'broken_link' => 'Link rusak',
                        'console_error' => 'Error JavaScript',
                        'failed_request' => 'Request gagal dimuat',
                        'http_error' => 'Halaman mengembalikan HTTP error',
                        default => 'Issue terdeteksi',
                    },
                    'explanation' => 'Pemeriksaan otomatis menemukan masalah pada halaman atau resource ini.',
                    'suggested_fix' => 'Periksa detail teknis dan perbaiki halaman atau resource yang terdampak.',
                    'expected' => null,
                    'actual' => $issue->message,
                    'severity' => 'medium',
                ]);
            }
        });

        Schema::table('issues', function (Blueprint $table) {
            $table->string('title')->nullable(false)->change();
            $table->text('explanation')->nullable(false)->change();
            $table->text('suggested_fix')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dropColumn([
                'title',
                'explanation',
                'suggested_fix',
                'expected',
                'actual',
                'severity',
            ]);
        });
    }
};
