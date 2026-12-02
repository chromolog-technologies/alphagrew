<?php

namespace App\Services\Placement;

use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\Student;
use App\Support\Campus\SkillCatalog;

/**
 * A coaching match between one student and one open role. It is a skill and CGPA
 * overlap, not a hiring decision.
 */
class JobMatcher
{
    /**
     * @return array{score: int, matchedSkills: list<string>, missingSkills: list<string>, reasons: list<string>}
     */
    public function score(Student $student, JobPosting $job): array
    {
        $student->loadMissing(['studentSkills.skill', 'academicSummary', 'resumes']);

        $have = $this->studentSkills($student);
        $need = collect($job->required_skills ?? [])
            ->map(fn ($name) => $this->label((string) $name))
            ->filter()
            ->unique(fn (array $skill) => $skill['key'])
            ->values();

        if ($need->isEmpty()) {
            $need = $this->tokens((string) $job->description)
                ->filter(fn (array $skill) => isset($have[$skill['key']]))
                ->take(8)
                ->values();
        }

        $matched = [];
        $missing = [];
        foreach ($need as $skill) {
            if (isset($have[$skill['key']])) {
                $matched[] = $skill['label'];
            } else {
                $missing[] = $skill['label'];
            }
        }

        $overlap = $need->isEmpty() ? 0.5 : count($matched) / max(1, $need->count());
        $cgpa = (float) ($student->academicSummary?->cgpa ?? $student->cgpa ?? 0);
        $cgpaScore = max(0, min(100, $cgpa * 10));
        $score = (int) round(($overlap * 80) + ($cgpaScore * 0.2));

        $reasons = [];
        if ($matched !== []) {
            $reasons[] = 'Skills in common: '.implode(', ', array_slice($matched, 0, 6)).'.';
        }
        if ($missing !== []) {
            $reasons[] = 'Not yet on the profile: '.implode(', ', array_slice($missing, 0, 6)).'.';
        }
        if ($cgpa > 0) {
            $reasons[] = 'CGPA '.number_format($cgpa, 2).' contributes to the score.';
        }
        if ($reasons === []) {
            $reasons[] = 'This role has no listed skills yet, so the score uses academics only.';
        }

        return [
            'score' => $score,
            'matchedSkills' => $matched,
            'missingSkills' => $missing,
            'reasons' => $reasons,
        ];
    }

    /** @return array<string, string> lookup key => display name */
    private function studentSkills(Student $student): array
    {
        $have = [];
        foreach ($student->studentSkills as $row) {
            $label = $this->label((string) $row->skill?->name);
            if ($label !== null) {
                $have[$label['key']] = $label['label'];
            }
        }

        $resume = $student->resumes->firstWhere('is_default', true) ?? $student->resumes->first();
        foreach ($this->resumeSkillNames($resume) as $name) {
            $label = $this->label($name);
            if ($label !== null) {
                $have[$label['key']] = $label['label'];
            }
        }

        return $have;
    }

    /** @return list<string> */
    public function resumeSkillNames(?Resume $resume): array
    {
        $skills = $resume?->parsed_data['skills'] ?? [];
        if (! is_array($skills)) {
            return [];
        }

        $names = [];
        foreach ($skills as $skill) {
            $name = is_string($skill) ? $skill : (is_array($skill) ? ($skill['name'] ?? null) : null);
            if (is_string($name) && trim($name) !== '') {
                $names[] = trim($name);
            }
        }

        return $names;
    }

    /** @return array{key: string, label: string}|null */
    private function label(string $name): ?array
    {
        $key = SkillCatalog::key($name);

        return $key === '' ? null : ['key' => $key, 'label' => trim($name)];
    }

    /** @return \Illuminate\Support\Collection<int, array{key: string, label: string}> */
    private function tokens(string $text)
    {
        preg_match_all('/[A-Za-z][A-Za-z0-9+#.]{1,30}/', $text, $matches);

        return collect($matches[0] ?? [])
            ->map(fn (string $word) => $this->label($word))
            ->filter()
            ->unique('key')
            ->values();
    }
}
