<?php

namespace App\Http\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OdooService
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct()
    {
        $this->baseUrl = rtrim(
            (string) config('services.odoo.url'), '/'
        );

        $this->apiKey = (string) config('services.odoo.api_key');

        if (!$this->baseUrl || !$this->apiKey) {
            throw new RuntimeException(
                'Odoo API configuration is missing.'
            );
        }
    }

    public function getCanteenMenu(
        int $warehouseId,
        int $posConfigId
    ): array {
        $response = Http::withHeaders([
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ])
        ->connectTimeout(5)
        ->timeout(15)
        ->get($this->baseUrl . '/api/skowla/canteen/menu', [
            'warehouse_id' => $warehouseId,
            'pos_config_id' => $posConfigId,
        ]);

        $response->throw();

        $data = $response->json();

        if (!is_array($data) || !($data['success'] ?? false)) {
            throw new RuntimeException(
                'Failed to retrieve canteen menu from Odoo.'
            );
        }

        return $data;
    }
}