<?php

namespace App\Services\Resumes;

use App\Models\JobPosting;
use App\Models\Resume;
use App\Services\Placement\JobMatcher;
use App\Support\Campus\SkillCatalog;

/**
 * Compares a parsed resume with a campus job, or with a job description the student pastes.
 */
class ResumeComparer
{
    public function __construct(private readonly JobMatcher $matcher)
    {
    }

    /**
     * @return array{score: int, matched: list<string>, missing: list<string>, jobTitle: string|null}
     */
    public function compare(Resume $resume, ?JobPosting $job, ?string $description): array
    {
        $have = [];
        foreach ($this->matcher->resumeSkillNames($resume) as $name) {
            $key = SkillCatalog::key($name);
            if ($key !== '') {
                $have[$key] = $name;
            }
        }

        $wanted = $job !== null
            ? collect($job->required_skills ?? [])->map(fn ($name) => (string) $name)->all()
            : $this->words((string) $description);

        $matched = [];
        $missing = [];
        $seen = [];
        foreach ($wanted as $name) {
            $key = SkillCatalog::key((string) $name);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if (isset($have[$key])) {
                $matched[] = $have[$key];
            } else {
                $missing[] = trim((string) $name);
            }
        }

        $score = $seen === [] ? 0 : (int) round(count($matched) / count($seen) * 100);

        return [
            'score' => $score,
            'matched' => $matched,
            'missing' => array_values(array_slice($missing, 0, 30)),
            'jobTitle' => $job?->title,
        ];
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        preg_match_all('/[A-Za-z][A-Za-z0-9+#.]{1,30}/', $text, $matches);

        return $matches[0] ?? [];
    }
}
