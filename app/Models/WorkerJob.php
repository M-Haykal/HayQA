<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerJob extends Model
{
    protected $fillable = ['test_run_id', 'payload', 'status', 'attempts', 'worker_id', 'locked_at', 'last_error'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'locked_at' => 'datetime'];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }
}
