<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TestRun extends Model
{
    protected $fillable = ['project_id', 'status', 'started_at', 'finished_at', 'summary', 'report_pdf_status', 'report_pdf_path'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'summary' => 'array'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function workerJob(): HasOne
    {
        return $this->hasOne(WorkerJob::class);
    }

    public function pageResults(): HasMany
    {
        return $this->hasMany(PageResult::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }
}
