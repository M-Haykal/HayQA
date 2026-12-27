<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PageResult extends Model
{
    protected $fillable = ['test_run_id', 'url', 'final_url', 'status_code', 'redirect_chain', 'screenshot_path', 'depth'];

    protected function casts(): array
    {
        return ['status_code' => 'integer', 'redirect_chain' => 'array', 'depth' => 'integer'];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }
}
