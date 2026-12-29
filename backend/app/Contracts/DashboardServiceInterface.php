<?php

namespace App\Contracts;

interface DashboardServiceInterface
{
    /**
     * Gather event and competition registration statistics and breakdowns.
     *
     * @return array<string, mixed>
     */
    public function getStats(): array;
}
