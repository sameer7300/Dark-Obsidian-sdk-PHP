<?php
/**
 * Dark Obsidian — WooCommerce Integration (PHP)
 *
 * Receives WooCommerce order webhooks and syncs them to Dark Obsidian.
 *
 * Setup:
 * 1. Deploy this file on a PHP server
 * 2. WooCommerce → Settings → Advanced → Webhooks
 * 3. Topic: Order created, Delivery URL: https://your-domain.com/woocommerce-webhook.php
 * 4. Set DARK_OBSIDIAN_API_KEY and WC_WEBHOOK_SECRET in your env
 */

declare(strict_types=1);

require_once __DIR__ . '/../DarkObsidian.php';

// ─── Configuration ────────────────────────────────────────────────────────────
$DO_API_KEY = $_ENV['DARK_OBSIDIAN_API_KEY'] ?? 'do_live_YOUR_KEY_HERE';
$WC_SECRET  = $_ENV['WC_WEBHOOK_SECRET'] ?? '';

// ─── Verify WooCommerce signature ─────────────────────────────────────────────
$rawBody = file_get_contents('php://input');
if (!empty($WC_SECRET)) {
    $sig      = $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? '';
    $expected = base64_encode(hash_hmac('sha256', $rawBody, $WC_SECRET, true));
    if ($sig !== $expected) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid signature']);
        exit;
    }
}

$topic   = $_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'] ?? '';
$wcOrder = json_decode($rawBody, true);

if (!$wcOrder || !in_array($topic, ['order.created', 'order.updated'], true)) {
    http_response_code(200);
    echo json_encode(['skipped' => true]);
    exit;
}

// ─── Sync order ───────────────────────────────────────────────────────────────
try {
    $client  = new DarkObsidian($DO_API_KEY);
    $result  = syncWooCommerceOrder($client, $wcOrder);

    http_response_code(200);
    echo json_encode(['synced' => true, 'order_number' => $result['order_number']]);
} catch (DarkObsidianException $e) {
    error_log("Dark Obsidian sync error: {$e->getMessage()} (code: {$e->errorCode})");
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// ─── Helper functions ─────────────────────────────────────────────────────────

function syncWooCommerceOrder(DarkObsidian $client, array $wcOrder): array
{
    $billing = $wcOrder['billing'] ?? [];

    // Map WooCommerce line items to Dark Obsidian items
    $items = [];
    foreach ($wcOrder['line_items'] ?? [] as $lineItem) {
        // Try to find product by SKU
        $sku = $lineItem['sku'] ?? '';
        if (!empty($sku)) {
            $products = $client->products->list(search: $sku);
            foreach ($products as $p) {
                if ($p['sku'] === $sku) {
                    $items[] = [
                        'product_id' => $p['id'],
                        'quantity'   => (int)$lineItem['quantity'],
                        'price'      => (float)$lineItem['price'],
                    ];
                    break;
                }
            }
        }
    }

    if (empty($items)) {
        throw new DarkObsidianException(
            'NO_PRODUCTS',
            "No matching products found for WC order #{$wcOrder['id']}",
            400
        );
    }

    $order = $client->orders->create($items, [
        'customer' => [
            'name'  => trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? '')),
            'email' => $billing['email'] ?? null,
            'phone' => $billing['phone'] ?? null,
        ],
        'payment_method'  => mapPaymentMethod($wcOrder['payment_method'] ?? 'cod'),
        'tax_amount'      => (float)($wcOrder['total_tax'] ?? 0),
        'shipping_amount' => (float)($wcOrder['shipping_total'] ?? 0),
        'discount_amount' => (float)($wcOrder['discount_total'] ?? 0),
        'send_invoice'    => false,
        'notes'           => "WooCommerce order #{$wcOrder['id']}",
    ]);

    error_log("Synced WC order #{$wcOrder['id']} → Dark Obsidian {$order['order_number']}");
    return $order;
}

function mapPaymentMethod(string $wcMethod): string
{
    return match ($wcMethod) {
        'bacs', 'cheque' => 'bank_transfer',
        'stripe', 'paypal', 'square' => 'card',
        default => 'cash',
    };
}
