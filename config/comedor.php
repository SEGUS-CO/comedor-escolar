<?php

// Application settings that are not per school (per-school settings live in the schools table).
return [
    // Quick-pick quantities on the treasury top-up screen. "month" and "school_year" are meal counts
    // (school days); see docs/ASSUMPTIONS.md.
    'top_up_shortcuts' => [1, 5, 10, 20, 'month' => 20, 'school_year' => 200],
];
