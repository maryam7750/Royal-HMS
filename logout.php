
<?php

require_once __DIR__ . '/config/session.php';

require_once __DIR__ . '/config/db.php';

// Determine cookie path
$cookiePath = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
    '/'
) . '/';

if ($cookiePath === '//') {
    $cookiePath = '/';
}

// Delete Remember Me token from database
if (isset($_COOKIE['royal_remember'])) {

    $parts = explode(':', $_COOKIE['royal_remember']);

    if (
        count($parts) === 2 &&
        preg_match('/^[a-f0-9]{24}$/', $parts[0])
    ) {

        $selector = $parts[0];

        $stmt = $conn->prepare(
            "DELETE FROM remember_tokens WHERE selector = ?"
        );

        $stmt->bind_param("s", $selector);
        $stmt->execute();
        $stmt->close();
    }
}

// Delete Remember Me cookie
setcookie('royal_remember', '', [
    'expires' => time() - 3600,
    'path' => $cookiePath,
    'secure' => !empty($_SERVER['HTTPS']) &&
                $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Clear all session variables
$_SESSION = [];

// Delete session cookie
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax'
        ]
    );
}

// Destroy session
session_destroy();

// Redirect to login
header("Location: login.php");
exit;

?>
