
<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// Check Admin Login
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Dashboard Statistics
$totalRooms = $conn->query("SELECT COUNT(*) AS total FROM rooms")->fetch_assoc()['total'];

$availableRooms = $conn->query(
    "SELECT COUNT(*) AS total FROM rooms WHERE status = 'available'"
)->fetch_assoc()['total'];

$totalCustomers = $conn->query(
    "SELECT COUNT(*) AS total FROM users WHERE role = 'customer'"
)->fetch_assoc()['total'];

$totalBookings = $conn->query(
    "SELECT COUNT(*) AS total FROM bookings"
)->fetch_assoc()['total'];

// Recent Bookings
$recentBookings = $conn->query("
    SELECT * FROM bookings
    ORDER BY id DESC
    LIMIT 5
");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard - Royal HMS</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-dashboard-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-wrapper">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <h2>ROYAL HMS</h2>

        <p>ADMIN MENU</p>

        <a href="dashboard.php" class="active">Dashboard</a>

        <a href="users.php">Users</a>

        <a href="rooms.php">Rooms</a>

        <a href="bookings.php">Bookings</a>

        <a href="payments.php">Payments</a>

        <a href="reports.php">Reports</a>

        <a href="../index.php" target="_blank">View Website</a>

        <a href="../logout.php">Logout</a>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="topbar">

            <h1>Admin Dashboard</h1>

            <div class="admin-name">
                Administrator
            </div>

            <!-- THEME SELECTOR -->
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

        </div>

        <!-- STATISTICS -->
        <div class="stats">

            <div class="stat-card">
                <h3>Total Rooms</h3>
                <h2><?= $totalRooms ?></h2>
            </div>

            <div class="stat-card">
                <h3>Available Rooms</h3>
                <h2><?= $availableRooms ?></h2>
            </div>

            <div class="stat-card">
                <h3>Total Customers</h3>
                <h2><?= $totalCustomers ?></h2>
            </div>

            <div class="stat-card">
                <h3>Total Bookings</h3>
                <h2><?= $totalBookings ?></h2>
            </div>

        </div>

        <!-- RECENT BOOKINGS -->
        <section class="recent-section">

            <h2>Recent Bookings</h2>

            <table>

                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Customer ID</th>
                        <th>Room ID</th>
                        <th>Check In</th>
                        <th>Check Out</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($recentBookings && $recentBookings->num_rows > 0): ?>

                        <?php while ($booking = $recentBookings->fetch_assoc()): ?>

                            <tr>
                                <td><?= htmlspecialchars($booking['id']) ?></td>

                                <td><?= htmlspecialchars($booking['user_id']) ?></td>

                                <td><?= htmlspecialchars($booking['room_id']) ?></td>

                                <td><?= htmlspecialchars($booking['check_in']) ?></td>

                                <td><?= htmlspecialchars($booking['check_out']) ?></td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5">No bookings found.</td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </section>

    </main>

</div>

</body>
</html>
