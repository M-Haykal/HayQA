<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $fillable = ['name', 'base_url', 'login_config', 'max_pages', 'max_depth', 'request_delay_ms', 'respect_robots_txt', 'ai_issue_enrichment'];

    protected function casts(): array
    {
        return ['login_config' => 'encrypted:array', 'respect_robots_txt' => 'boolean', 'ai_issue_enrichment' => 'boolean'];
    }

    public function testRuns(): HasMany
    {
        return $this->hasMany(TestRun::class);
    }
}
