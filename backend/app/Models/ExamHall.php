<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamHall extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['name', 'capacity', 'location'];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    public function seats(): HasMany
    {
        return $this->hasMany(ExamSeat::class);
    }
}
