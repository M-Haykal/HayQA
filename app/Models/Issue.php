<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Issue extends Model
{
    protected $fillable = [
        'test_run_id',
        'page_result_id',
        'type',
        'message',
        'detail',
        'title',
        'explanation',
        'suggested_fix',
        'expected',
        'actual',
        'severity',
        'ai_enriched',
    ];

    protected function casts(): array
    {
        return ['detail' => 'array', 'ai_enriched' => 'boolean'];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function pageResult(): BelongsTo
    {
        return $this->belongsTo(PageResult::class);
    }
}
