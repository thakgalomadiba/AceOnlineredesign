
<?php
session_start();
require 'public/partials/db.php';

header('Content-Type: application/json');

function respond($success, $message, $data = []) {
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $data));
    exit;
}

// Authentication
if (!isset($_SESSION['customer_id'])) {
    http_response_code(401);
    respond(false, 'Please log in again.');
}

// POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond(false, 'Invalid request method.');
}

// CSRF protection
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    respond(false, 'Security validation failed. Refresh the page.');
}

$customerId = (int) $_SESSION['customer_id'];
$productId = (int) ($_POST['product_id'] ?? 0);
$action = $_POST['action'] ?? '';

if (
    $productId <= 0 ||
    !in_array($action, ['increase', 'decrease', 'remove'], true)
) {
    http_response_code(400);
    respond(false, 'Invalid cart request.');
}

try {
    $conn->begin_transaction();

    // Lock customer's active cart
    $stmt = $conn->prepare("
        SELECT id
        FROM cart
        WHERE customer_id = ? AND status = 'active'
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param("i", $customerId);
    $stmt->execute();

    $cart = $stmt->get_result()->fetch_assoc();

    if (!$cart) {
        $conn->rollback();
        http_response_code(404);
        respond(false, 'Active cart not found.');
    }

    $cartId = (int) $cart['id'];

    // Get product and cart item
    $stmt = $conn->prepare("
        SELECT
            ci.id,
            ci.quantity,
            p.price,
            p.stock_quantity,
            p.is_active
        FROM cart_items ci
        INNER JOIN products p ON p.id = ci.product_id
        WHERE ci.cart_id = ? AND ci.product_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param("ii", $cartId, $productId);
    $stmt->execute();

    $item = $stmt->get_result()->fetch_assoc();

    if (!$item) {
        $conn->rollback();
        http_response_code(404);
        respond(false, 'Product not found in your cart.');
    }

    $quantity = (int) $item['quantity'];
    $stock = (int) $item['stock_quantity'];
    $price = (float) $item['price'];

    if ($action === 'remove') {

        $stmt = $conn->prepare("
            DELETE FROM cart_items
            WHERE id = ? AND cart_id = ?
        ");
        $stmt->bind_param("ii", $item['id'], $cartId);
        $stmt->execute();

    } else {

        if ((int) $item['is_active'] !== 1 || $stock < 1) {
            $conn->rollback();
            http_response_code(409);
            respond(false, 'This product is currently unavailable.');
        }

        if ($action === 'increase') {
            if ($quantity >= $stock) {
                $conn->rollback();
                http_response_code(409);
                respond(false, 'Maximum available stock reached.');
            }

            $quantity++;

        } elseif ($action === 'decrease') {
            $quantity = max(1, $quantity - 1);
        }

        $stmt = $conn->prepare("
            UPDATE cart_items
            SET quantity = ?, unit_price = ?
            WHERE id = ? AND cart_id = ?
        ");

        $stmt->bind_param(
            "idii",
            $quantity,
            $price,
            $item['id'],
            $cartId
        );
        $stmt->execute();
    }

    // Recalculate total using current database prices
    $stmt = $conn->prepare("
        SELECT
            COALESCE(SUM(ci.quantity * p.price), 0) AS total,
            COALESCE(SUM(ci.quantity), 0) AS item_count
        FROM cart_items ci
        INNER JOIN products p ON p.id = ci.product_id
        WHERE ci.cart_id = ?
    ");

    $stmt->bind_param("i", $cartId);
    $stmt->execute();

    $summary = $stmt->get_result()->fetch_assoc();

    $conn->commit();

    respond(true, 'Cart updated successfully.', [
        'quantity' => $action === 'remove' ? 0 : $quantity,
        'subtotal' => $action === 'remove' ? 0 : $price * $quantity,
        'total' => (float) $summary['total'],
        'item_count' => (int) $summary['item_count'],
        'removed' => $action === 'remove'
    ]);

} catch (Throwable $e) {

    $conn->rollback();

    error_log('Cart update error: ' . $e->getMessage());

    http_response_code(500);
    respond(false, 'Something went wrong updating your cart.');
}
