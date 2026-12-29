<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// Admin access protection
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: ../login.php");
    exit;
}

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Handle payment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $action = $_POST['action'] ?? '';

        // RECORD NEW PAYMENT
        if ($action === 'add') {

            $booking_id = filter_var(
                $_POST['booking_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $amountInput = trim($_POST['amount'] ?? '');
            $method = $_POST['payment_method'] ?? '';
            $status = $_POST['payment_status'] ?? '';
            $transaction_id = trim($_POST['transaction_id'] ?? '');

            $allowedMethods = [
                'cash',
                'card',
                'mobile_money'
            ];

            $allowedStatuses = [
                'pending',
                'paid',
                'failed'
            ];

            if (
                !$booking_id ||
                !is_numeric($amountInput) ||
                !is_finite((float)$amountInput) ||
                (float)$amountInput <= 0 ||
                !in_array($method, $allowedMethods, true) ||
                !in_array($status, $allowedStatuses, true) ||
                strlen($transaction_id) > 100
            ) {
                $error = "Please enter valid payment information.";
            } else {

                // Verify booking exists
                $check = $conn->prepare(
                    "SELECT id FROM bookings WHERE id = ?"
                );

                if (!$check) {
                    $error = "Unable to verify booking.";
                } else {

                    $check->bind_param("i", $booking_id);
                    $check->execute();

                    $bookingExists = $check->get_result()->num_rows > 0;

                    $check->close();

                    if (!$bookingExists) {
                        $error = "Selected booking does not exist.";
                    } else {

                        $amount = round((float)$amountInput, 2);

                        $transactionValue = $transaction_id !== ''
                            ? $transaction_id
                            : null;

                        $stmt = $conn->prepare(
                            "INSERT INTO payments
                            (
                                booking_id,
                                amount,
                                payment_method,
                                payment_status,
                                transaction_id,
                                payment_date
                            )
                            VALUES (?, ?, ?, ?, ?, NOW())"
                        );

                        if (!$stmt) {
                            $error = "Unable to prepare payment.";
                        } else {

                            $stmt->bind_param(
                                "idsss",
                                $booking_id,
                                $amount,
                                $method,
                                $status,
                                $transactionValue
                            );

                            if ($stmt->execute()) {

                                $stmt->close();

                                header("Location: payments.php?success=added");
                                exit;

                            } else {
                                $error = "Unable to record payment.";
                            }

                            $stmt->close();
                        }
                    }
                }
            }

        }

        // UPDATE PAYMENT STATUS
        elseif ($action === 'update_status') {

            $payment_id = filter_var(
                $_POST['payment_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $status = $_POST['payment_status'] ?? '';

            $allowedStatuses = [
                'pending',
                'paid',
                'failed'
            ];

            if (
                !$payment_id ||
                !in_array($status, $allowedStatuses, true)
            ) {
                $error = "Invalid payment information.";
            } else {

                // Verify payment exists
                $check = $conn->prepare(
                    "SELECT id FROM payments WHERE id = ?"
                );

                if (!$check) {
                    $error = "Unable to verify payment.";
                } else {

                    $check->bind_param("i", $payment_id);
                    $check->execute();

                    $paymentExists = $check->get_result()->num_rows > 0;

                    $check->close();

                    if (!$paymentExists) {
                        $error = "Payment does not exist.";
                    } else {

                        $stmt = $conn->prepare(
                            "UPDATE payments
                             SET payment_status = ?
                             WHERE id = ?"
                        );

                        if (!$stmt) {
                            $error = "Unable to prepare payment update.";
                        } else {

                            $stmt->bind_param(
                                "si",
                                $status,
                                $payment_id
                            );

                            if ($stmt->execute()) {

                                $stmt->close();

                                header("Location: payments.php?success=updated");
                                exit;

                            } else {
                                $error = "Unable to update payment.";
                            }

                            $stmt->close();
                        }
                    }
                }
            }

        } else {
            $error = "Invalid action.";
        }
    }
}

// Success messages
if (isset($_GET['success'])) {

    if ($_GET['success'] === 'added') {
        $success = "Payment recorded successfully.";
    } elseif ($_GET['success'] === 'updated') {
        $success = "Payment status updated successfully.";
    }
}

// Payment statistics
$statsQuery = $conn->query(
    "SELECT
        COUNT(*) AS total_payments,

        COALESCE(SUM(CASE
            WHEN payment_status = 'paid' THEN amount
            ELSE 0
        END), 0) AS paid_amount,

        COALESCE(SUM(CASE
            WHEN payment_status = 'pending' THEN amount
            ELSE 0
        END), 0) AS pending_amount,

        COALESCE(SUM(CASE
            WHEN payment_status = 'failed' THEN amount
            ELSE 0
        END), 0) AS failed_amount,

        COALESCE(SUM(CASE
            WHEN payment_status = 'paid' THEN 1
            ELSE 0
        END), 0) AS paid_count,

        COALESCE(SUM(CASE
            WHEN payment_status = 'pending' THEN 1
            ELSE 0
        END), 0) AS pending_count,

        COALESCE(SUM(CASE
            WHEN payment_status = 'failed' THEN 1
            ELSE 0
        END), 0) AS failed_count

    FROM payments"
);

$stats = $statsQuery
    ? $statsQuery->fetch_assoc()
    : [
        'total_payments' => 0,
        'paid_amount' => 0,
        'pending_amount' => 0,
        'failed_amount' => 0,
        'paid_count' => 0,
        'pending_count' => 0,
        'failed_count' => 0
    ];

// Get bookings for payment form
$bookingsResult = $conn->query(
    "SELECT
        b.id,
        b.total_price,
        u.full_name,
        r.room_number
    FROM bookings b
    INNER JOIN users u ON b.user_id = u.id
    INNER JOIN rooms r ON b.room_id = r.id
    ORDER BY b.id DESC"
);

// Get all payments
$paymentsResult = $conn->query(
    "SELECT
        p.id,
        p.booking_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.transaction_id,
        p.payment_date,
        u.full_name,
        u.email,
        r.room_number
    FROM payments p
    INNER JOIN bookings b ON p.booking_id = b.id
    INNER JOIN users u ON b.user_id = u.id
    INNER JOIN rooms r ON b.room_id = r.id
    ORDER BY p.id DESC"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payments Management - Royal HMS</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="admin-payments-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-layout">

    <aside class="sidebar">

        <h2>ROYAL HMS</h2>

        <a href="dashboard.php">Dashboard</a>
        <a href="users.php">Users</a>
        <a href="rooms.php">Rooms</a>
        <a href="bookings.php">Bookings</a>
        <a href="payments.php" class="active">Payments</a>
        <a href="reports.php">Reports</a>
        <a href="../logout.php">Logout</a>

    </aside>

    <main class="main-content">

        <div class="page-header">

            <h1>Payments Management</h1>

            <p>Record and manage customer payments.</p>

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

        <!-- PAYMENT STATISTICS -->

        <section class="stats-grid">

            <div class="stat-card">

                <p>Total Payments</p>

                <h2 class="purple">
                    <?php echo (int)$stats['total_payments']; ?>
                </h2>

            </div>

            <div class="stat-card">

                <p>Paid Amount</p>

                <h2 class="green">
                    $<?php echo number_format((float)$stats['paid_amount'], 2); ?>
                </h2>

                <small>
                    <?php echo (int)$stats['paid_count']; ?> payments
                </small>

            </div>

            <div class="stat-card">

                <p>Pending Amount</p>

                <h2 class="orange">
                    $<?php echo number_format((float)$stats['pending_amount'], 2); ?>
                </h2>

                <small>
                    <?php echo (int)$stats['pending_count']; ?> payments
                </small>

            </div>

            <div class="stat-card">

                <p>Failed Amount</p>

                <h2 class="red">
                    $<?php echo number_format((float)$stats['failed_amount'], 2); ?>
                </h2>

                <small>
                    <?php echo (int)$stats['failed_count']; ?> payments
                </small>

            </div>

        </section>

        <!-- RECORD PAYMENT -->

        <section class="panel">

            <h2>Record New Payment</h2>

            <form method="POST" action="payments.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="add"
                >

                <div class="form-grid">

                    <div class="form-group full">

                        <label>Select Booking</label>

                        <select name="booking_id" id="booking_id" required>

                            <option value="">Choose a booking</option>

                            <?php if ($bookingsResult): ?>

                                <?php while ($booking = $bookingsResult->fetch_assoc()): ?>

                                    <option
                                        value="<?php echo (int)$booking['id']; ?>"
                                        data-amount="<?php echo htmlspecialchars($booking['total_price']); ?>"
                                    >

                                        Booking #<?php echo (int)$booking['id']; ?>

                                        -
                                        <?php echo htmlspecialchars($booking['full_name']); ?>

                                        -
                                        Room <?php echo htmlspecialchars($booking['room_number']); ?>

                                        -
                                        $<?php echo number_format((float)$booking['total_price'], 2); ?>

                                    </option>

                                <?php endwhile; ?>

                            <?php endif; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Payment Amount ($)</label>

                        <input
                            type="number"
                            name="amount"
                            id="amount"
                            min="0.01"
                            step="0.01"
                            placeholder="Enter amount"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Payment Method</label>

                        <select name="payment_method" required>

                            <option value="">Select Method</option>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="mobile_money">Mobile Money</option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Payment Status</label>

                        <select name="payment_status" required>

                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                            <option value="failed">Failed</option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Transaction ID (Optional)</label>

                        <input
                            type="text"
                            name="transaction_id"
                            maxlength="100"
                            placeholder="Enter transaction ID"
                        >

                    </div>

                </div>

                <br>

                <button type="submit" class="primary-btn">
                    Record Payment
                </button>

            </form>

        </section>

        <!-- ALL PAYMENTS -->

        <section class="panel">

            <h2>All Payments</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Payment ID</th>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Email</th>
                            <th>Room</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Transaction ID</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Update</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($paymentsResult && $paymentsResult->num_rows > 0): ?>

                            <?php while ($payment = $paymentsResult->fetch_assoc()): ?>

                                <tr>

                                    <td><?php echo (int)$payment['id']; ?></td>

                                    <td>#<?php echo (int)$payment['booking_id']; ?></td>

                                    <td><?php echo htmlspecialchars($payment['full_name']); ?></td>

                                    <td><?php echo htmlspecialchars($payment['email']); ?></td>

                                    <td><?php echo htmlspecialchars($payment['room_number']); ?></td>

                                    <td>$<?php echo number_format((float)$payment['amount'], 2); ?></td>

                                    <td>
                                        <?php
                                        echo htmlspecialchars(
                                            ucwords(
                                                str_replace(
                                                    '_',
                                                    ' ',
                                                    $payment['payment_method']
                                                )
                                            )
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($payment['transaction_id'] ?? '-'); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo $payment['payment_date']
                                            ? htmlspecialchars(
                                                date(
                                                    'd M Y',
                                                    strtotime($payment['payment_date'])
                                                )
                                            )
                                            : '-';
                                        ?>
                                    </td>

                                    <td>

                                        <span class="status <?php echo htmlspecialchars($payment['payment_status']); ?>">
                                            <?php echo htmlspecialchars($payment['payment_status']); ?>
                                        </span>

                                    </td>

                                    <td>

                                        <form
                                            method="POST"
                                            action="payments.php"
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
                                                name="payment_id"
                                                value="<?php echo (int)$payment['id']; ?>"
                                            >

                                            <select name="payment_status" required>

                                                <option
                                                    value="pending"
                                                    <?php echo $payment['payment_status'] === 'pending' ? 'selected' : ''; ?>
                                                >
                                                    Pending
                                                </option>

                                                <option
                                                    value="paid"
                                                    <?php echo $payment['payment_status'] === 'paid' ? 'selected' : ''; ?>
                                                >
                                                    Paid
                                                </option>

                                                <option
                                                    value="failed"
                                                    <?php echo $payment['payment_status'] === 'failed' ? 'selected' : ''; ?>
                                                >
                                                    Failed
                                                </option>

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
                                <td colspan="11" class="empty-payments-cell">
                                    No payments recorded yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<script>

// Automatically fill the booking's total price

const bookingSelect = document.getElementById('booking_id');
const amountInput = document.getElementById('amount');

bookingSelect.addEventListener('change', function () {

    const selectedOption = this.options[this.selectedIndex];

    if (selectedOption.dataset.amount) {
        amountInput.value = selectedOption.dataset.amount;
    } else {
        amountInput.value = '';
    }

});

</script>

</body>
</html>