<?php
session_start();
require 'public/partials/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // Initialize variables
    $id = null;
    $full_name = null;
    $hash = null;
    $role = null;

    $stmt = $conn->prepare("SELECT id, full_name, password_hash, role FROM customers WHERE email = ? AND is_active = 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($id, $full_name, $hash, $role);

    $userFound = $stmt->fetch();
    $stmt->close();

    if ($userFound && password_verify($password, $hash)) {

        session_regenerate_id(true);

        $_SESSION['customer_id'] = $id;
        $_SESSION['customer_name'] = $full_name;
        $_SESSION['customer_role'] = $role;

        if ($role === 'admin') {
            header("Location: admin/index.php");
            exit;
        } else {
            header("Location: index.php");
            exit;
        }

    } else {
        $error = "Invalid email or password";
    }
}
?>

<?php require 'public/partials/header.php'; ?>


<div class="auth-container">
    <div class="auth-card">

        <h1>Welcome Back</h1>
        <p class="auth-description">
            Login to your Orvexa account.
        </p>

        <?php if (isset($error)): ?>
            <div class="auth-error">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="auth-form">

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
                placeholder="Password"
                required
            >

            <button type="submit" class="primary-btn">
                Login
            </button>

        </form>

        <p class="auth-footer">
            Don't have an account?
            <a href="register.php">Register here</a>
        </p>

    </div>
</div>


<?php require 'public/partials/footer.php'; ?>