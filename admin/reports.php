
<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// Admin access protection
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$error = "";

// Helper function for total counts
function getTotal($conn, $sql) {
    $result = $conn->query($sql);

    if (!$result) {
        return 0;
    }

    $row = $result->fetch_assoc();

    return (int)($row['total'] ?? 0);
}

// Total users
$totalUsers = getTotal(
    $conn,
    "SELECT COUNT(*) AS total FROM users"
);

// Total rooms
$totalRooms = getTotal(
    $conn,
    "SELECT COUNT(*) AS total FROM rooms"
);

// Total bookings
$totalBookings = getTotal(
    $conn,
    "SELECT COUNT(*) AS total FROM bookings"
);

// Total revenue from paid payments only
$revenueResult = $conn->query(
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'"
);

$totalRevenue = 0;

if ($revenueResult) {
    $revenueRow = $revenueResult->fetch_assoc();
    $totalRevenue = (float)($revenueRow['total'] ?? 0);
} else {
    $error = "Unable to load revenue information.";
}

// Booking status report
$bookingStatusResult = $conn->query(
    "SELECT status, COUNT(*) AS total
     FROM bookings
     GROUP BY status"
);

$bookingStatuses = [
    'pending' => 0,
    'confirmed' => 0,
    'cancelled' => 0,
    'completed' => 0
];

if ($bookingStatusResult) {

    while ($row = $bookingStatusResult->fetch_assoc()) {

        $status = $row['status'];

        if (array_key_exists($status, $bookingStatuses)) {
            $bookingStatuses[$status] = (int)$row['total'];
        }
    }

} else {
    $error = "Unable to load booking status report.";
}

// Payment status report
$paymentStatusResult = $conn->query(
    "SELECT payment_status,
            COUNT(*) AS total,
            COALESCE(SUM(amount), 0) AS amount
     FROM payments
     GROUP BY payment_status"
);

$paymentStatuses = [
    'paid' => ['count' => 0, 'amount' => 0],
    'pending' => ['count' => 0, 'amount' => 0],
    'failed' => ['count' => 0, 'amount' => 0]
];

if ($paymentStatusResult) {

    while ($row = $paymentStatusResult->fetch_assoc()) {

        $status = $row['payment_status'];

        if (array_key_exists($status, $paymentStatuses)) {

            $paymentStatuses[$status] = [
                'count' => (int)$row['total'],
                'amount' => (float)$row['amount']
            ];
        }
    }

} else {
    $error = "Unable to load payment status report.";
}

// Room status report
$roomStatusResult = $conn->query(
    "SELECT status, COUNT(*) AS total
     FROM rooms
     GROUP BY status"
);

$roomStatuses = [
    'available' => 0,
    'occupied' => 0,
    'maintenance' => 0
];

if ($roomStatusResult) {

    while ($row = $roomStatusResult->fetch_assoc()) {

        $status = $row['status'];

        if (array_key_exists($status, $roomStatuses)) {
            $roomStatuses[$status] = (int)$row['total'];
        }
    }

} else {
    $error = "Unable to load room status report.";
}

// Recent bookings
$recentBookings = $conn->query(
    "SELECT
        b.id,
        b.check_in,
        b.check_out,
        b.total_price,
        b.status,
        u.full_name,
        r.room_number
     FROM bookings b
     INNER JOIN users u ON b.user_id = u.id
     INNER JOIN rooms r ON b.room_id = r.id
     ORDER BY b.id DESC
     LIMIT 10"
);

if (!$recentBookings) {
    $error = "Unable to load recent bookings.";
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reports - Royal HMS</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-reports-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-layout">

    <aside class="sidebar">

        <h2>ROYAL HMS</h2>

        <a href="dashboard.php">Dashboard</a>
        <a href="users.php">Users</a>
        <a href="rooms.php">Rooms</a>
        <a href="bookings.php">Bookings</a>
        <a href="payments.php">Payments</a>
        <a href="reports.php" class="active">Reports</a>
        <a href="../logout.php">Logout</a>

    </aside>

    <main class="main-content">

        <div class="page-header">

            <div>
                <h1>Reports & Analytics</h1>
                <p>Overview of Royal HMS hotel activities.</p>
            </div>

            <button class="print-btn" onclick="window.print()">
                Print Report
            </button>

        </div>

        <?php if ($error): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- GENERAL STATISTICS -->

        <section class="stats-grid">

            <div class="stat-card">
                <p>Total Users</p>
                <h2 class="purple">
                    <?php echo $totalUsers; ?>
                </h2>
            </div>

            <div class="stat-card">
                <p>Total Rooms</p>
                <h2 class="blue">
                    <?php echo $totalRooms; ?>
                </h2>
            </div>

            <div class="stat-card">
                <p>Total Bookings</p>
                <h2 class="orange">
                    <?php echo $totalBookings; ?>
                </h2>
            </div>

            <div class="stat-card">
                <p>Total Revenue</p>
                <h2 class="green">
                    $<?php echo number_format($totalRevenue, 2); ?>
                </h2>
            </div>

        </section>

        <section class="reports-grid">

            <!-- BOOKING REPORT -->

            <div class="panel">

                <h2>Booking Status Report</h2>

                <?php foreach ($bookingStatuses as $status => $count): ?>

                    <div class="report-row">

                        <span class="status <?php echo htmlspecialchars($status); ?>">
                            <?php echo htmlspecialchars(ucfirst($status)); ?>
                        </span>

                        <strong><?php echo $count; ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- PAYMENT REPORT -->

            <div class="panel">

                <h2>Payment Status Report</h2>

                <?php foreach ($paymentStatuses as $status => $data): ?>

                    <div class="report-row">

                        <span class="status <?php echo htmlspecialchars($status); ?>">
                            <?php echo htmlspecialchars(ucfirst($status)); ?>
                        </span>

                        <div class="payment-report-amount">
                            <strong><?php echo $data['count']; ?></strong>
                            <br>
                            <small>
                                $<?php echo number_format($data['amount'], 2); ?>
                            </small>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

        <!-- ROOM STATUS REPORT -->

        <section class="panel">

            <h2>Room Status Report</h2>

            <?php foreach ($roomStatuses as $status => $count): ?>

                <div class="report-row">

                    <span class="status <?php echo htmlspecialchars($status); ?>">
                        <?php echo htmlspecialchars(ucfirst($status)); ?>
                    </span>

                    <strong><?php echo $count; ?> Rooms</strong>

                </div>

            <?php endforeach; ?>

        </section>

        <!-- RECENT BOOKINGS -->

        <section class="panel">

            <h2>Recent Bookings</h2>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Room</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Total Price</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($recentBookings && $recentBookings->num_rows > 0): ?>

                        <?php while ($booking = $recentBookings->fetch_assoc()): ?>

                            <tr>

                                <td>#<?php echo (int)$booking['id']; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($booking['full_name']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($booking['room_number']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($booking['check_in']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($booking['check_out']); ?>
                                </td>

                                <td>
                                    $<?php echo number_format((float)$booking['total_price'], 2); ?>
                                </td>

                                <td>
                                    <span class="status <?php echo htmlspecialchars($booking['status']); ?>">
                                        <?php echo htmlspecialchars(ucfirst($booking['status'])); ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-report-cell">
                                No bookings available.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <p class="report-footer-note">
            Royal HMS - Hotel Management System Report
        </p>

    </main>

</div>

</body>
</html>
