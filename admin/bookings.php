
<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// Allow admin only
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: ../login.php");
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Update booking status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";

    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'update_status') {

            $booking_id = (int)($_POST['booking_id'] ?? 0);
            $status = $_POST['status'] ?? '';

            $allowedStatuses = [
                'pending',
                'confirmed',
                'cancelled',
                'completed'
            ];

            if (
                $booking_id <= 0 ||
                !in_array($status, $allowedStatuses, true)
            ) {
                $error = "Invalid booking information.";

            } else {

                $check = $conn->prepare(
                    "SELECT id FROM bookings WHERE id = ?"
                );

                if (!$check) {
                    $error = "Unable to process booking.";

                } else {

                    $check->bind_param("i", $booking_id);
                    $check->execute();

                    $bookingExists = $check->get_result()->num_rows > 0;

                    $check->close();

                    if (!$bookingExists) {

                        $error = "Booking not found.";

                    } else {

                        $stmt = $conn->prepare(
                            "UPDATE bookings
                             SET status = ?
                             WHERE id = ?"
                        );

                        if (!$stmt) {

                            $error = "Unable to update booking status.";

                        } else {

                            $stmt->bind_param(
                                "si",
                                $status,
                                $booking_id
                            );

                            if ($stmt->execute()) {

                                $stmt->close();

                                header("Location: bookings.php?success=updated");
                                exit;

                            } else {

                                $error = "Unable to update booking status.";
                            }

                            $stmt->close();
                        }
                    }
                }
            }
        }
    }
}

// Success message
if (
    isset($_GET['success']) &&
    $_GET['success'] === 'updated'
) {
    $success = "Booking status updated successfully.";
}

// Search bookings
$search = trim($_GET['search'] ?? '');
$searchStmt = null;
$bookingsResult = false;

$sql = "SELECT
    b.id,
    b.user_id,
    b.room_id,
    b.check_in,
    b.check_out,
    b.guests,
    b.total_price,
    b.status,
    b.created_at,
    u.full_name,
    u.email,
    r.room_number,
    r.room_type
FROM bookings b
INNER JOIN users u ON b.user_id = u.id
INNER JOIN rooms r ON b.room_id = r.id";

if ($search !== '') {

    $searchValue = "%{$search}%";

    $sql .= " WHERE
        u.full_name LIKE ?
        OR u.email LIKE ?
        OR r.room_number LIKE ?
        OR b.status LIKE ?";

    $sql .= " ORDER BY b.id DESC";

    $searchStmt = $conn->prepare($sql);

    if ($searchStmt) {

        $searchStmt->bind_param(
            "ssss",
            $searchValue,
            $searchValue,
            $searchValue,
            $searchValue
        );

        if ($searchStmt->execute()) {
            $bookingsResult = $searchStmt->get_result();
        } else {
            $error = "Unable to load bookings. Please try again.";
        }

    } else {
        $error = "Unable to load bookings. Please try again.";
    }

} else {

    $sql .= " ORDER BY b.id DESC";

    $bookingsResult = $conn->query($sql);

    if (!$bookingsResult) {
        $error = "Unable to load bookings. Please try again.";
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Bookings Management - Royal HMS</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-bookings-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-layout">

    <aside class="sidebar">

        <h2>ROYAL HMS</h2>

        <a href="dashboard.php">Dashboard</a>
        <a href="users.php">Users</a>
        <a href="rooms.php">Rooms</a>
        <a href="bookings.php" class="active">Bookings</a>
        <a href="payments.php">Payments</a>
        <a href="reports.php">Reports</a>
        <a href="../logout.php">Logout</a>

    </aside>

    <main class="main-content">

        <div class="page-header">

            <h1>Bookings Management</h1>

            <p>View and manage customer room bookings.</p>

        </div>

        <?php if ($success): ?>

            <div class="message success">
                <?php echo htmlspecialchars($success); ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="message error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <section class="panel">

            <h2>All Bookings</h2>

            <form method="GET" action="bookings.php" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search customer, room or status..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <button type="submit" class="primary-btn">
                    Search
                </button>

                <a href="bookings.php" class="btn cancel-btn">
                    Reset
                </a>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Email</th>
                            <th>Room</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Guests</th>
                            <th>Total Price</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($bookingsResult && $bookingsResult->num_rows > 0): ?>

                            <?php while ($booking = $bookingsResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?php echo (int)$booking['id']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($booking['full_name']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($booking['email']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($booking['room_number']); ?>
                                        -
                                        <?php echo htmlspecialchars($booking['room_type']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($booking['check_in']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($booking['check_out']); ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$booking['guests']; ?>
                                    </td>

                                    <td>
                                        $<?php echo number_format((float)$booking['total_price'], 2); ?>
                                    </td>

                                    <td>

                                        <span class="status <?php echo htmlspecialchars($booking['status']); ?>">

                                            <?php echo htmlspecialchars($booking['status']); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <form
                                            method="POST"
                                            action="bookings.php"
                                            class="status-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="booking_id"
                                                value="<?php echo (int)$booking['id']; ?>"
                                            >

                                            <select name="status" required>

                                                <?php
                                                $statuses = [
                                                    'pending',
                                                    'confirmed',
                                                    'cancelled',
                                                    'completed'
                                                ];

                                                foreach ($statuses as $statusOption):
                                                ?>

                                                    <option
                                                        value="<?php echo htmlspecialchars($statusOption); ?>"
                                                        <?php echo $booking['status'] === $statusOption ? 'selected' : ''; ?>
                                                    >
                                                        <?php echo ucfirst($statusOption); ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit" class="primary-btn">
                                                Update
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="10" class="empty-bookings-cell">
                                    No bookings found.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php

// Close prepared statement
if ($searchStmt instanceof mysqli_stmt) {
    $searchStmt->close();
}

?>
