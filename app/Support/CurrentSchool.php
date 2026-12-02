<?php

namespace App\Support;

use App\Models\School;

/**
 * The school the current request works in. Bound as a scoped singleton (one per request).
 *
 * Phase 1: the tenant middleware sets it after authenticating the user and checking they hold a
 * role in that school, and sets the database context (app.school_id) at the same time.
 * SetLocale, SchoolTime and Money read it.
 */
final class CurrentSchool
{
    private ?School $school = null;

    public function set(?School $school): void
    {
        $this->school = $school;
    }

    public function get(): ?School
    {
        return $this->school;
    }

    public function id(): ?int
    {
        return $this->school?->id;
    }
}
