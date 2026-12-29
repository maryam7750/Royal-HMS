
<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Royal HMS - Hotel Management System</title>

    <link rel="stylesheet" href="/hms/assets/css/style.css">
</head>
<body data-theme="<?= htmlspecialchars($currentTheme) ?>">

<header class="main-header">
    <div class="container navbar">

        <a href="/hms/index.php" class="logo">
            ROYAL <span>HMS</span>
        </a>

        <nav>
            <a href="/hms/index.php">Home</a>
            <a href="/hms/pages/about.php">About</a>
            <a href="/hms/pages/rooms.php">Rooms</a>
            <a href="/hms/pages/booking.php">Booking</a>
            <a href="/hms/pages/contact.php">Contact</a>
        </nav>

        <div class="nav-buttons">

            <form method="POST" action="">
                <select name="theme" onchange="this.form.submit()">
                    <option value="light" <?= $currentTheme === 'light' ? 'selected' : '' ?>>
                        Light Mode
                    </option>

                    <option value="dark" <?= $currentTheme === 'dark' ? 'selected' : '' ?>>
                        Dark Mode
                    </option>
                </select>
            </form>

            <?php if (isset($_SESSION['user_id'])): ?>

                <a href="/hms/logout.php" class="logout-btn">
                    Logout
                </a>

            <?php else: ?>

                <a href="/hms/login.php" class="login-btn">
                    Login
                </a>

                <a href="/hms/register.php" class="register-btn">
                    Register
                </a>

            <?php endif; ?>

        </div>

    </div>
</header>

</body>
</html>
