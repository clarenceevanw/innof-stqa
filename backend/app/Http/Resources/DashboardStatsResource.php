<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardStatsResource extends JsonResource
{
    /**
     * Transform dashboard statistics payload into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'eventStats' => $this->resource['eventStats'],
            'compStats' => $this->resource['compStats'],
            'eventBreakdown' => $this->resource['eventBreakdown'],
            'compBreakdown' => $this->resource['compBreakdown'],
        ];
    }
}
