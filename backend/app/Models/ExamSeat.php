<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamSeat extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['exam_id', 'exam_hall_id', 'student_id', 'seat_label'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(ExamHall::class, 'exam_hall_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
