<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assessment extends Model
{
    use BelongsToInstitution;

    public const KINDS = ['aptitude', 'technical'];

    protected $fillable = [
        'title', 'kind', 'subject_id', 'job_posting_id', 'question_ids', 'duration_minutes',
        'pass_percent', 'status', 'created_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'question_ids' => 'array',
            'duration_minutes' => 'integer',
            'pass_percent' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
