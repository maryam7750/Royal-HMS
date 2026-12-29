
<?php

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/theme.php';
require_once __DIR__ . '/config/db.php';

// Cookie path
$cookiePath = '/hms/';

$error = "";

// Redirect logged-in users
function redirectUser($role)
{
    if ($role === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: pages/booking.php");
    }
    exit;
}

// Store user session
function createUserSession($user)
{
    session_regenerate_id(true);

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['role'] = $user['role'];

    $_SESSION['last_activity'] = time();
}

// Remove remember token and cookie
function removeRememberToken($conn, $cookiePath)
{
    if (isset($_COOKIE['royal_remember'])) {

        $parts = explode(':', $_COOKIE['royal_remember']);

        if (count($parts) === 2) {

            $stmt = $conn->prepare(
                "DELETE FROM remember_tokens WHERE selector = ?"
            );

            $stmt->bind_param("s", $parts[0]);
            $stmt->execute();
            $stmt->close();
        }
    }

    setcookie('royal_remember', '', [
        'expires' => time() - 3600,
        'path' => $cookiePath,
        'secure' => !empty($_SERVER['HTTPS']) &&
                    $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Create remember me cookie
function createRememberToken($conn, $userId, $cookiePath)
{
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));

    $tokenHash = hash('sha256', $validator);

    $expires = time() + (30 * 24 * 60 * 60);

    $expiresAt = date('Y-m-d H:i:s', $expires);

    $stmt = $conn->prepare(
        "INSERT INTO remember_tokens
        (user_id, selector, token_hash, expires_at)
        VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "isss",
        $userId,
        $selector,
        $tokenHash,
        $expiresAt
    );

    $stmt->execute();
    $stmt->close();

    setcookie('royal_remember', $selector . ':' . $validator, [
        'expires' => $expires,
        'path' => $cookiePath,
        'secure' => !empty($_SERVER['HTTPS']) &&
                    $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// Redirect logged-in users
if (isset($_SESSION['user_id'])) {

    redirectUser($_SESSION['role'] ?? '');

}

// Automatic login using remember cookie
if (isset($_COOKIE['royal_remember'])) {

    $parts = explode(':', $_COOKIE['royal_remember']);

    if (count($parts) === 2) {

        [$selector, $validator] = $parts;

        if (
            preg_match('/^[a-f0-9]{24}$/', $selector) &&
            preg_match('/^[a-f0-9]{64}$/', $validator)
        ) {

            $stmt = $conn->prepare(
                "SELECT rt.token_hash, rt.user_id,
                        u.id, u.full_name, u.email,
                        u.role, u.status
                 FROM remember_tokens rt
                 JOIN users u ON rt.user_id = u.id
                 WHERE rt.selector = ?
                 AND rt.expires_at > NOW()
                 LIMIT 1"
            );

            $stmt->bind_param("s", $selector);
            $stmt->execute();

            $rememberUser = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (
                $rememberUser &&
                hash_equals(
                    $rememberUser['token_hash'],
                    hash('sha256', $validator)
                ) &&
                $rememberUser['status'] === 'active' &&
                in_array(
                    $rememberUser['role'],
                    ['admin', 'customer'],
                    true
                )
            ) {

                $stmt = $conn->prepare(
                    "DELETE FROM remember_tokens WHERE selector = ?"
                );

                $stmt->bind_param("s", $selector);
                $stmt->execute();
                $stmt->close();

                createUserSession($rememberUser);

                createRememberToken(
                    $conn,
                    $rememberUser['id'],
                    $cookiePath
                );

                redirectUser($rememberUser['role']);

            } else {

                removeRememberToken($conn, $cookiePath);
            }

        } else {

            removeRememberToken($conn, $cookiePath);
        }

    } else {

        removeRememberToken($conn, $cookiePath);
    }
}

// Login submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $rememberMe = isset($_POST['remember_me']);

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password, role, status
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$user || !password_verify($password, $user['password'])) {

            $error = "Invalid email or password.";

        } elseif ($user['status'] !== 'active') {

            $error = "Your account is not active. Please contact the administrator.";

        } elseif (!in_array($user['role'], ['admin', 'customer'], true)) {

            $error = "Your account role is not authorized.";

        } else {

            removeRememberToken($conn, $cookiePath);

            createUserSession($user);

            if ($rememberMe) {

                createRememberToken(
                    $conn,
                    $user['id'],
                    $cookiePath
                );
            }

            redirectUser($user['role']);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Royal HMS</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="login-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

    <div class="login-container">

        <div class="login-heading">

            <span>ROYAL HMS</span>

            <h1>Welcome Back</h1>

            <p>Login to continue your booking.</p>

        </div>

        <?php if (isset($_GET['expired']) && $_GET['expired'] === '1'): ?>

            <div class="login-error">
                Your session has expired due to 5 minutes of inactivity.
                Please login again.
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="login-error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >

            </div>

            <div class="remember-me">

                <label>
                    <input
                        type="checkbox"
                        name="remember_me"
                        value="1"
                        <?= isset($_POST['remember_me']) ? 'checked' : '' ?>
                    >
                    Remember Me
                </label>

            </div>

            <button type="submit" class="login-btn">
                Login
            </button>

        </form>

        <div class="login-footer">
            Royal Hotel Management System
        </div>

    </div>

</body>

</html>
