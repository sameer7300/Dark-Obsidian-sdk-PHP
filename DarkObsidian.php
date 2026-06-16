<?php
/**
 * Dark Obsidian PHP SDK
 * PHP 8.0+, uses cURL. No composer dependencies required.
 *
 * @version 1.0.0
 * @docs https://darkobsedian.sameergul.com/docs
 */

declare(strict_types=1);

// ─── Error ────────────────────────────────────────────────────────────────────

class DarkObsidianException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus,
        public readonly ?string $docs = null
    ) {
        parent::__construct($message, $httpStatus);
    }
}

// ─── Base Resource ────────────────────────────────────────────────────────────

abstract class DarkObsidianResource
{
    public function __construct(protected DarkObsidian $client) {}

    protected function request(string $method, string $path, array $body = [], array $params = []): array
    {
        return $this->client->request($method, $path, $body, $params);
    }
}

// ─── Products ─────────────────────────────────────────────────────────────────

class DarkObsidianProducts extends DarkObsidianResource
{
    public function list(
        ?string $search = null,
        ?string $categoryId = null,
        ?bool $inStock = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($search !== null) $params['search'] = $search;
        if ($categoryId !== null) $params['category_id'] = $categoryId;
        if ($inStock !== null) $params['in_stock'] = $inStock ? 'true' : 'false';
        return $this->request('GET', '/products', [], $params)['data'];
    }

    public function get(string $id): array
    {
        return $this->request('GET', "/products/{$id}")['data'];
    }

    public function create(string $name, float $price, array $extra = []): array
    {
        return $this->request('POST', '/products', array_merge(['name' => $name, 'price' => $price], $extra))['data'];
    }

    public function update(string $id, array $data): array
    {
        return $this->request('PUT', "/products/{$id}", $data)['data'];
    }

    public function delete(string $id): array
    {
        return $this->request('DELETE', "/products/{$id}")['data'];
    }
}

// ─── Orders ───────────────────────────────────────────────────────────────────

class DarkObsidianOrders extends DarkObsidianResource
{
    public function list(
        ?string $customerId = null,
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($customerId !== null) $params['customer_id'] = $customerId;
        if ($status !== null) $params['status'] = $status;
        return $this->request('GET', '/orders', [], $params)['data'];
    }

    public function get(string $id): array
    {
        return $this->request('GET', "/orders/{$id}")['data'];
    }

    /**
     * Create a complete sale. Dark Obsidian automatically:
     * - Deducts stock from warehouse
     * - Finds or creates the customer
     * - Awards loyalty points (1 per currency unit)
     * - Creates invoice (if send_invoice: true)
     * - Updates financial reports
     * - Fires sale.completed webhook
     *
     * @param array $items [['product_id' => '...', 'quantity' => 2], ...]
     * @param array $options Additional options (customer, payment_method, send_invoice, ...)
     */
    public function create(array $items, array $options = []): array
    {
        $body = array_merge(['items' => $items], $options);
        return $this->request('POST', '/orders', $body)['data'];
    }
}

// ─── Customers ────────────────────────────────────────────────────────────────

class DarkObsidianCustomers extends DarkObsidianResource
{
    public function list(?string $search = null, int $page = 1, int $perPage = 20): array
    {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($search !== null) $params['search'] = $search;
        return $this->request('GET', '/customers', [], $params)['data'];
    }

    public function get(string $id): array
    {
        return $this->request('GET', "/customers/{$id}")['data'];
    }

    public function create(string $name, array $extra = []): array
    {
        return $this->request('POST', '/customers', array_merge(['name' => $name], $extra))['data'];
    }

    public function update(string $id, array $data): array
    {
        return $this->request('PUT', "/customers/{$id}", $data)['data'];
    }

    public function delete(string $id): array
    {
        return $this->request('DELETE', "/customers/{$id}")['data'];
    }
}

// ─── Inventory ────────────────────────────────────────────────────────────────

class DarkObsidianInventory extends DarkObsidianResource
{
    public function list(?string $warehouseId = null, int $page = 1, int $perPage = 20): array
    {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($warehouseId !== null) $params['warehouse_id'] = $warehouseId;
        return $this->request('GET', '/inventory', [], $params)['data'];
    }

    public function adjust(string $productId, int $quantity, string $reason, ?string $warehouseId = null): array
    {
        $body = ['product_id' => $productId, 'quantity' => $quantity, 'reason' => $reason];
        if ($warehouseId !== null) $body['warehouse_id'] = $warehouseId;
        return $this->request('POST', '/inventory/adjust', $body)['data'];
    }

    public function transfer(string $productId, string $fromWarehouseId, string $toWarehouseId, int $quantity): array
    {
        return $this->request('POST', '/inventory/transfer', [
            'product_id' => $productId,
            'from_warehouse_id' => $fromWarehouseId,
            'to_warehouse_id' => $toWarehouseId,
            'quantity' => $quantity,
        ])['data'];
    }
}

// ─── Invoices ─────────────────────────────────────────────────────────────────

class DarkObsidianInvoices extends DarkObsidianResource
{
    public function list(?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($status !== null) $params['status'] = $status;
        return $this->request('GET', '/invoices', [], $params)['data'];
    }

    public function get(string $id): array
    {
        return $this->request('GET', "/invoices/{$id}")['data'];
    }

    public function create(string $customerId, array $items, array $extra = []): array
    {
        return $this->request('POST', '/invoices', array_merge([
            'customer_id' => $customerId,
            'items' => $items,
        ], $extra))['data'];
    }

    public function updateStatus(string $id, string $status): array
    {
        return $this->request('PUT', "/invoices/{$id}", ['status' => $status])['data'];
    }
}

// ─── Analytics ────────────────────────────────────────────────────────────────

class DarkObsidianAnalytics extends DarkObsidianResource
{
    public function dashboard(int $days = 30): array
    {
        return $this->request('GET', '/analytics/dashboard', [], ['days' => $days])['data'];
    }

    public function revenue(int $days = 30): array
    {
        return $this->request('GET', '/analytics/revenue', [], ['days' => $days])['data'];
    }

    public function topProducts(int $days = 30, int $limit = 10): array
    {
        return $this->request('GET', '/analytics/top-products', [], ['days' => $days, 'limit' => $limit])['data'];
    }

    public function customers(int $days = 30): array
    {
        return $this->request('GET', '/analytics/customers', [], ['days' => $days])['data'];
    }
}

// ─── AI ───────────────────────────────────────────────────────────────────────

class DarkObsidianAI extends DarkObsidianResource
{
    public function analyze(string $question): array
    {
        return $this->request('POST', '/ai/analyze', ['question' => $question])['data'];
    }
}

// ─── Loyalty ──────────────────────────────────────────────────────────────────

class DarkObsidianLoyalty extends DarkObsidianResource
{
    public function getCustomerPoints(string $customerId): array
    {
        return $this->request('GET', "/loyalty/customers/{$customerId}")['data'];
    }

    public function redeem(string $customerId, int $points, ?string $saleId = null): array
    {
        $body = ['customer_id' => $customerId, 'points' => $points];
        if ($saleId !== null) $body['sale_id'] = $saleId;
        return $this->request('POST', '/loyalty/redeem', $body)['data'];
    }
}

// ─── Webhooks ─────────────────────────────────────────────────────────────────

class DarkObsidianWebhooks extends DarkObsidianResource
{
    public function list(int $page = 1, int $perPage = 20): array
    {
        return $this->request('GET', '/webhooks', [], ['page' => $page, 'per_page' => $perPage])['data'];
    }

    public function get(string $id): array
    {
        return $this->request('GET', "/webhooks/{$id}")['data'];
    }

    public function create(string $url, array $events, bool $isActive = true): array
    {
        return $this->request('POST', '/webhooks', [
            'url'       => $url,
            'events'    => $events,
            'is_active' => $isActive,
        ])['data'];
    }

    public function update(string $id, array $data): array
    {
        return $this->request('PUT', "/webhooks/{$id}", $data)['data'];
    }

    public function delete(string $id): array
    {
        return $this->request('DELETE', "/webhooks/{$id}")['data'];
    }
}

// ─── Main Client ──────────────────────────────────────────────────────────────

class DarkObsidian
{
    private const DEFAULT_BASE_URL = 'https://qatxonlxvtgxvqjgfxpl.supabase.co/functions/v1/api';

    public readonly DarkObsidianProducts $products;
    public readonly DarkObsidianOrders $orders;
    public readonly DarkObsidianCustomers $customers;
    public readonly DarkObsidianInventory $inventory;
    public readonly DarkObsidianInvoices $invoices;
    public readonly DarkObsidianAnalytics $analytics;
    public readonly DarkObsidianAI $ai;
    public readonly DarkObsidianLoyalty $loyalty;
    public readonly DarkObsidianWebhooks $webhooks;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = self::DEFAULT_BASE_URL
    ) {
        if (empty($apiKey)) {
            throw new \InvalidArgumentException('apiKey is required');
        }

        $this->products  = new DarkObsidianProducts($this);
        $this->orders    = new DarkObsidianOrders($this);
        $this->customers = new DarkObsidianCustomers($this);
        $this->inventory = new DarkObsidianInventory($this);
        $this->invoices  = new DarkObsidianInvoices($this);
        $this->analytics = new DarkObsidianAnalytics($this);
        $this->ai        = new DarkObsidianAI($this);
        $this->loyalty   = new DarkObsidianLoyalty($this);
        $this->webhooks  = new DarkObsidianWebhooks($this);
    }

    public function request(string $method, string $path, array $body = [], array $params = []): array
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        ]);

        if (in_array(strtoupper($method), ['POST', 'PUT', 'PATCH']) && !empty($body)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new DarkObsidianException('CURL_ERROR', $curlError, 0);
        }

        $data = json_decode($responseBody, true);
        if ($data === null) {
            throw new DarkObsidianException('PARSE_ERROR', 'Invalid JSON response', $httpCode);
        }

        if ($httpCode >= 400 || ($data['success'] ?? true) === false) {
            $err = $data['error'] ?? [];
            throw new DarkObsidianException(
                $err['code'] ?? 'API_ERROR',
                $err['message'] ?? "HTTP {$httpCode}",
                $httpCode,
                $err['docs'] ?? null
            );
        }

        return $data;
    }
}
