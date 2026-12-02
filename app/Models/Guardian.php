<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guardian extends Model
{
    protected $table = 'guardians';

    protected $guarded = ['id'];

    public function students()
    {
        return $this->belongsToMany(Student::class, 'student_guardians')->withPivot(['relationship', 'is_primary']);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_names.' '.$this->last_names);
    }
}
