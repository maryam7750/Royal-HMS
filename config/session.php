
<?php

// Session Security Settings
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

$cookiePath = '/hms/';

if (session_status() === PHP_SESSION_NONE) {

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Session Timeout: 5 Minutes
$sessionTimeout = 300;

// Check whether the user is logged in
if (isset($_SESSION['user_id'])) {

    // Check last activity
    if (isset($_SESSION['last_activity'])) {

        if (time() - $_SESSION['last_activity'] >= $sessionTimeout) {

            // Mark session as expired
            $_SESSION = [];

            // Delete Remember Me cookie
            if (isset($_COOKIE['royal_remember'])) {

                $parts = explode(':', $_COOKIE['royal_remember']);

                if (count($parts) === 2) {

                    require_once __DIR__ . '/db.php';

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
                'secure' => $https,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);

            // Delete session cookie
            if (ini_get('session.use_cookies')) {

                $params = session_get_cookie_params();

                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => 'Lax'
                ]);
            }

            session_destroy();

            // Redirect with expiry message
            header("Location: /hms/login.php?expired=1");
            exit;
        }
    }

    // Update last activity time
    $_SESSION['last_activity'] = time();
}

?>
