<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A school (tenant). country_code, currency_code, default_locale, timezone, min_top_up_units and the
 * service hours form its regional settings (permission settings.regional); gateway_fee_mode and
 * top_up_shortcuts its payment settings (permission schools.manage). Identity, colors, logo, contact and
 * messages are the "Identity and contact" settings (schools.manage; see App\Support\Branding). is_demo is
 * set only by the demo SQL, never from the application.
 */
#[Fillable([
    'code', 'name', 'tax_id', 'country_code', 'currency_code', 'default_locale', 'timezone',
    'low_balance_threshold_units', 'min_top_up_units', 'service_starts_at', 'service_ends_at',
    'gateway_fee_mode', 'top_up_shortcuts', 'active', 'created_by', 'updated_by',
    'short_name', 'motto', 'logo_path', 'brand_primary_color', 'brand_accent_color', 'brand_font', 'sticker_logo',
    'contact_phone', 'contact_email', 'contact_address', 'website_url', 'portal_welcome', 'login_message',
])]
class School extends Model
{
    public const FEE_SCHOOL_ABSORBS = 'SCHOOL_ABSORBS';

    public const FEE_GUARDIAN_PAYS = 'GUARDIAN_PAYS';

    protected $table = 'schools';

    protected function casts(): array
    {
        return [
            'low_balance_threshold_units' => 'integer',
            'min_top_up_units' => 'integer',
            'top_up_shortcuts' => 'array',
            'active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }
}
