<?php

namespace App\Http\Controllers;

use App\Contracts\DashboardServiceInterface;
use App\Http\Resources\DashboardStatsResource;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardServiceInterface $dashboardService
    ) {}

    public function getStats()
    {
        $stats = $this->dashboardService->getStats();

        return $this->success(
            'Berhasil mengambil data statistik dashboard.',
            new DashboardStatsResource($stats)
        );
    }
}
