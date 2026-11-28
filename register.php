<?php
session_start();
require 'public/partials/db.php';
require 'public/partials/header.php';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $rawPassword = $_POST['password'];
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $confirmPassword = trim($_POST['confirm_password']);

    if ($rawPassword !== $confirmPassword) {
        $error = "Passwords do not match.";
    } elseif (strlen($rawPassword) < 8) {
        $error = "Password must be at least 8 characters long.";
    } else {

    // Validate password length
    if (strlen($rawPassword) < 8) {

        $error = "Password must be at least 8 characters long.";

    } else {

        // Hash password only after validation
        $password_hash = password_hash($rawPassword, PASSWORD_DEFAULT);

        // Check if email exists
        $stmt = $conn->prepare("SELECT id FROM customers WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {

            $error = "Email already exsists! Please use a different email";

        } else {

            // Insert customer
            $stmt = $conn->prepare("
                INSERT INTO customers (full_name, email, password_hash, phone)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->bind_param("ssss", $full_name, $email, $password_hash, $phone);

            if ($stmt->execute()) {

                $customer_id = $stmt->insert_id;

                if (!empty($address)) {
                    $city = 'Johannesburg';
                    $province = 'Gauteng';
                    $postal_code = '';

                    $addrStmt = $conn->prepare("
                        INSERT INTO addresses
                        (customer_id, address_line1, city, province, postal_code, is_default)
                        VALUES (?, ?, ?, ?, ?, 1)
                    ");

                    $addrStmt->bind_param(
                        "issss",
                        $customer_id,
                        $address,
                        $city,
                        $province,
                        $postal_code
                    );

                    $addrStmt->execute();
                    $addrStmt->close();
                }

                $_SESSION['customer_id'] = $customer_id;
                $_SESSION['customer_name'] = $full_name;
                $_SESSION['customer_role'] = 'customer';

                header("Location: checkout.php");
                exit;

            } else {
                $error = "Registration failed. Try again!";
            }
        }}

        $stmt->close();
    }
}

?>

<!-- MAIN CONTENT -->

<div class="auth-container">
    <div class="auth-card">

        <h1>Create Account</h1>
        <p class="auth-description">
            Join Orvexa and start shopping.
        </p>

        <?php if (isset($error)): ?>
            <div class="auth-error">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="auth-form">

            <input
                type="text"
                name="name"
                placeholder="Full Name"
                value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                required
            >

            <input
                type="email"
                name="email"
                placeholder="Email Address"
                value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                required
            >

            <input
                type="password"
                name="password"
                placeholder="Password (minimum 8 characters)"
                minlength="8"
                required
            >

            <input
                type="password"
                name="confirm_password"
                placeholder="Confirm Password"
                required
            >

            <input
                type="text"
                name="phone"
                placeholder="Phone Number"
                value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
            >

            <textarea
                name="address"
                placeholder="Delivery Address"
            ><?php echo htmlspecialchars($_POST['address'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>

            <button type="submit" class="primary-btn">
                Create Account
            </button>

        </form>

        <p class="auth-footer">
            Already have an account?
            <a href="login.php">Login here</a>
        </p>

    </div>
</div>


<?php require 'public/partials/footer.php'; ?>