<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Siapa yang sudah mengisi survei (supaya tidak mengisi dua kali). Tidak terhubung ke jawabannya.
 */
#[Fillable(['survey_id', 'employee_id', 'submitted_on'])]
class SurveyParticipation extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['submitted_on' => 'immutable_date'];
    }
}
