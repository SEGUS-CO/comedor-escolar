<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentQrToken extends Model
{
    protected $table = 'student_qr_tokens';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
