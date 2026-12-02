<?php

namespace App\Http\Controllers;

use App\Models\MealPrice;
use App\Services\Dashboard\DashboardService;
use App\Support\SchoolTime;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardService $dashboard): View
    {
        $today = SchoolTime::today()->toDateString();
        $price = MealPrice::query()->where('valid_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $today))->first();

        return view('dashboard', $dashboard->metrics() + ['price' => $price]);
    }
}
