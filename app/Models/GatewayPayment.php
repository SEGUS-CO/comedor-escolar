<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayPayment extends Model
{
    protected $table = 'gateway_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_gateway_response' => 'array'];
    }

    public function topUp()
    {
        return $this->belongsTo(TopUp::class);
    }
}
