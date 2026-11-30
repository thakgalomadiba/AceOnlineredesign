
<?php
session_start();
require 'public/partials/db.php';

// Require authenticated customer
if (!isset($_SESSION['customer_id'])) {
    header("Location: login.php");
    exit;
}

$customerId = (int) $_SESSION['customer_id'];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$productsInCart = [];
$total = 0;

// Retrieve active cart
$stmt = $conn->prepare("
    SELECT id
    FROM cart
    WHERE customer_id = ? AND status = 'active'
    LIMIT 1
");

$stmt->bind_param("i", $customerId);
$stmt->execute();

$cart = $stmt->get_result()->fetch_assoc();
$cartId = $cart ? (int) $cart['id'] : null;

// Fetch cart products
if ($cartId) {

    $stmt = $conn->prepare("
        SELECT
            ci.product_id,
            ci.quantity,
            p.name,
            p.price,
            p.stock_quantity,
            p.is_active,
            pi.image_path
        FROM cart_items ci
        INNER JOIN products p ON ci.product_id = p.id
        LEFT JOIN product_images pi
            ON pi.product_id = p.id
            AND pi.is_primary = 1
        WHERE ci.cart_id = ?
        ORDER BY ci.id DESC
    ");

    $stmt->bind_param("i", $cartId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($item = $result->fetch_assoc()) {

        $price = (float) $item['price'];
        $quantity = (int) $item['quantity'];
        $subtotal = $price * $quantity;

        $total += $subtotal;

        $productsInCart[] = [
            'id' => (int) $item['product_id'],
            'name' => $item['name'],
            'price' => $price,
            'quantity' => $quantity,
            'stock' => (int) $item['stock_quantity'],
            'active' => (int) $item['is_active'],
            'subtotal' => $subtotal,
            'image' => $item['image_path'] ?: 'default.png'
        ];
    }
}
?>

<?php include 'public/partials/header.php'; ?>

<div class="container shopping-cart-page">

    <div class="cart-heading">
        <h1>Your Shopping Cart</h1>
        <p>Review your items before checking out.</p>
    </div>

    <div id="cart-message" class="cart-message" role="status"
         aria-live="polite"></div>

    <?php if (!empty($productsInCart)): ?>

        <div class="cart-layout">

            <div class="cart-items" id="cart-items">

                <?php foreach ($productsInCart as $item): ?>

                    <div class="cart-item"
                         data-product-id="<?= $item['id'] ?>">

                        <div class="cart-image-wrapper">
                            <img
                                src="public/uploads/products/<?= htmlspecialchars($item['image']) ?>"
                                alt="<?= htmlspecialchars($item['name']) ?>"
                                class="cart-product-image"
                            >
                        </div>

                        <div class="cart-product-details">

                            <h3><?= htmlspecialchars($item['name']) ?></h3>

                            <p class="cart-unit-price">
                                R<?= number_format($item['price'], 2) ?>
                            </p>

                            <?php if ($item['active'] !== 1 || $item['stock'] < 1): ?>
                                <p class="cart-unavailable">
                                    Currently unavailable
                                </p>
                            <?php endif; ?>

                            <div class="cart-item-controls">

                                <form
                                    method="POST"
                                    action="cart_action.php"
                                    class="cart-action-form"
                                >

                                    <input type="hidden"
                                           name="product_id"
                                           value="<?= $item['id'] ?>">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= htmlspecialchars($csrfToken) ?>">

                                    <div class="quantity-control">

                                        <button
                                            type="submit"
                                            name="action"
                                            value="decrease"
                                            aria-label="Decrease quantity"
                                            <?= $item['quantity'] <= 1 ? 'disabled' : '' ?>
                                        >−</button>

                                        <span data-quantity>
                                            <?= $item['quantity'] ?>
                                        </span>

                                        <button
                                            type="submit"
                                            name="action"
                                            value="increase"
                                            aria-label="Increase quantity"
                                            <?= $item['quantity'] >= $item['stock'] || $item['active'] !== 1 ? 'disabled' : '' ?>
                                        >+</button>

                                    </div>

                                    <button
                                        type="submit"
                                        name="action"
                                        value="remove"
                                        class="btn-remove"
                                    >
                                        Remove
                                    </button>

                                </form>

                            </div>

                            <p class="cart-subtotal">
                                Subtotal:
                                <strong data-subtotal>
                                    R<?= number_format($item['subtotal'], 2) ?>
                                </strong>
                            </p>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <aside class="cart-summary" id="cart-summary">

                <h2>Order Summary</h2>

                <div class="summary-row">
                    <span>Subtotal</span>
                    <strong id="cart-total">
                        R<?= number_format($total, 2) ?>
                    </strong>
                </div>

                <p class="cart-shipping-note">
                    Delivery costs will be calculated at checkout.
                </p>

                <a href="checkout.php" class="btn-checkout">
                    Proceed to Checkout
                </a>

                <a href="products.php" class="btn-continue">
                    Continue Shopping
                </a>

            </aside>

        </div>

    <?php else: ?>

        <div class="empty-cart" id="empty-cart">
            <h2>Your cart is empty</h2>
            <p>You haven't added any products yet.</p>

            <a href="products.php" class="btn-checkout">
                Explore Products
            </a>
        </div>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {

    const cartItems = document.getElementById('cart-items');
    const cartMessage = document.getElementById('cart-message');
    const cartTotal = document.getElementById('cart-total');
    const cartSummary = document.getElementById('cart-summary');

    if (!cartItems) return;

    const currency = new Intl.NumberFormat('en-ZA', {
        style: 'currency',
        currency: 'ZAR'
    });

    function showMessage(message, isError = false) {
        cartMessage.textContent = message;
        cartMessage.classList.toggle('error', isError);
        cartMessage.classList.add('visible');
    }

    function updateHeaderCartCount(count) {
        const cartCount = document.querySelector(
            '#cart-count, .cart-count'
        );

        if (cartCount) {
            cartCount.textContent = count;
        }
    }

    cartItems.addEventListener('submit', async (event) => {

        const form = event.target.closest('.cart-action-form');

        if (!form) return;

        event.preventDefault();

        const button = event.submitter;

        if (!button) return;

        const action = button.value;

        if (action === 'remove' &&
            !confirm('Remove this product from your cart?')) {
            return;
        }

        const originalText = button.textContent;
        const formButtons = form.querySelectorAll('button');

        formButtons.forEach(btn => btn.disabled = true);

        button.textContent = 'Please wait...';

        const formData = new FormData(form);
        formData.set('action', action);

        try {

            const response = await fetch('cart_action.php', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to update cart.');
            }

            const cartItem = form.closest('.cart-item');

            if (data.removed) {

                cartItem.remove();

            } else {

                const quantityDisplay =
                    cartItem.querySelector('[data-quantity]');

                const subtotalDisplay =
                    cartItem.querySelector('[data-subtotal]');

                quantityDisplay.textContent = data.quantity;

                subtotalDisplay.textContent =
                    currency.format(data.subtotal);

                const decreaseButton =
                    form.querySelector('[value="decrease"]');

                const increaseButton =
                    form.querySelector('[value="increase"]');

                decreaseButton.disabled = data.quantity <= 1;

                // Use the stock limit from the server-rendered page.
                const stockLimit = parseInt(
                    increaseButton.dataset.stock ||
                    increaseButton.getAttribute('data-stock') ||
                    '0',
                    10
                );

                // The server remains authoritative on stock.
                // A rejected increase displays an error without changing quantity.
                increaseButton.disabled =
                    stockLimit > 0 && data.quantity >= stockLimit;
            }

            cartTotal.textContent = currency.format(data.total);

            updateHeaderCartCount(data.item_count);

            if (data.item_count === 0) {

                cartItems.remove();

                if (cartSummary) {
                    cartSummary.remove();
                }

                const emptyCart = document.createElement('div');
                emptyCart.className = 'empty-cart';
                emptyCart.id = 'empty-cart';

                const heading = document.createElement('h2');
                heading.textContent = 'Your cart is empty';

                const paragraph = document.createElement('p');
                paragraph.textContent = "You haven't added any products yet.";

                const link = document.createElement('a');
                link.href = 'products.php';
                link.className = 'btn-checkout';
                link.textContent = 'Explore Products';

                emptyCart.append(heading, paragraph, link);

                document.querySelector('.cart-container')
                    .appendChild(emptyCart);
            }

            showMessage('Your cart has been updated.');

        } catch (error) {

            showMessage(error.message, true);

        } finally {

            if (document.body.contains(form)) {

                formButtons.forEach(btn => {
                    btn.disabled = false;
                });

                const quantityDisplay =
                    form.closest('.cart-item')
                        ?.querySelector('[data-quantity]');

                if (quantityDisplay) {
                    const quantity = parseInt(
                        quantityDisplay.textContent,
                        10
                    );

                    form.querySelector('[value="decrease"]')
                        .disabled = quantity <= 1;
                }

                button.textContent = originalText;
            }
        }

    });

});
</script>

<?php include 'public/partials/footer.php'; ?>
