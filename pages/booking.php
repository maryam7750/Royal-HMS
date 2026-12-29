
<?php
require_once __DIR__ . '/../config/session.php';

require_once __DIR__ . '/../config/db.php';

// Customer login protection
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

$error = "";
$success = "";

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Success message after redirect
if (isset($_SESSION['booking_success'])) {
    $success = $_SESSION['booking_success'];
    unset($_SESSION['booking_success']);
}

// Get customer information
$userStmt = $conn->prepare(
    "SELECT full_name, email, phone
     FROM users
     WHERE id = ? AND role = 'customer' AND status = 'active'"
);

if (!$userStmt) {
    die("Unable to load customer information.");
}

$userStmt->bind_param("i", $user_id);
$userStmt->execute();

$customer = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

if (!$customer) {
    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

// Get available rooms
$roomsResult = $conn->query(
    "SELECT id, room_number, room_type, price,
            capacity, description, image
     FROM rooms
     WHERE status = 'available'
     ORDER BY price ASC"
);

if (!$roomsResult) {
    die("Unable to load available rooms.");
}

// Booking submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    $room_id = filter_var(
        $_POST['room_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $guests = filter_var(
        $_POST['guests'] ?? '',
        FILTER_VALIDATE_INT
    );

    $check_in = trim($_POST['check_in'] ?? '');
    $check_out = trim($_POST['check_out'] ?? '');

    // CSRF validation
    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION['csrf_token'], $csrf_token)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    }

    // Required fields
    elseif (
        !$room_id ||
        !$guests ||
        $check_in === '' ||
        $check_out === ''
    ) {
        $error = "Please complete all booking fields.";
    }

    // Validate date format
    else {

        $date1 = DateTime::createFromFormat('!Y-m-d', $check_in);
        $date2 = DateTime::createFromFormat('!Y-m-d', $check_out);

        $validCheckIn = $date1 &&
            $date1->format('Y-m-d') === $check_in;

        $validCheckOut = $date2 &&
            $date2->format('Y-m-d') === $check_out;

        if (!$validCheckIn || !$validCheckOut) {
            $error = "Please enter valid booking dates.";
        }

        elseif (
            $check_in < date('Y-m-d') ||
            $check_out <= $check_in
        ) {
            $error = "Please select valid booking dates.";
        }

        elseif ($guests < 1) {
            $error = "At least one guest is required.";
        }

        else {

            // Get selected available room
            $stmt = $conn->prepare(
                "SELECT id, price, capacity
                 FROM rooms
                 WHERE id = ? AND status = 'available'"
            );

            if (!$stmt) {
                $error = "Unable to process your booking.";
            } else {

                $stmt->bind_param("i", $room_id);
                $stmt->execute();

                $room = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$room) {
                    $error = "Selected room is not available.";
                }

                elseif ($guests > (int)$room['capacity']) {
                    $error = "Guest number exceeds room capacity.";
                }

                else {

                    // Check overlapping bookings
                    $checkStmt = $conn->prepare(
                        "SELECT id
                         FROM bookings
                         WHERE room_id = ?
                         AND status IN ('pending', 'confirmed')
                         AND check_in < ?
                         AND check_out > ?
                         LIMIT 1"
                    );

                    if (!$checkStmt) {
                        $error = "Unable to check room availability.";
                    } else {

                        $checkStmt->bind_param(
                            "iss",
                            $room_id,
                            $check_out,
                            $check_in
                        );

                        $checkStmt->execute();

                        $conflict =
                            $checkStmt->get_result()->num_rows > 0;

                        $checkStmt->close();

                        if ($conflict) {
                            $error = "This room is already booked for these dates.";
                        }

                        else {

                            // Calculate booking price
                            $nights = $date1->diff($date2)->days;

                            $total_price =
                                $nights * (float)$room['price'];

                            // Insert booking
                            $bookingStmt = $conn->prepare(
                                "INSERT INTO bookings
                                (user_id, room_id, check_in, check_out,
                                 guests, total_price, status)
                                VALUES (?, ?, ?, ?, ?, ?, 'pending')"
                            );

                            if (!$bookingStmt) {
                                $error = "Unable to process your booking.";
                            } else {

                                $bookingStmt->bind_param(
                                    "iissid",
                                    $user_id,
                                    $room_id,
                                    $check_in,
                                    $check_out,
                                    $guests,
                                    $total_price
                                );

                                if ($bookingStmt->execute()) {

                                    $bookingStmt->close();

                                    $_SESSION['booking_success'] =
                                        "Your booking has been submitted successfully!";

                                    // Regenerate CSRF token
                                    $_SESSION['csrf_token'] =
                                        bin2hex(random_bytes(32));

                                    // POST-Redirect-GET
                                    header("Location: booking.php");
                                    exit;

                                } else {
                                    $error = "Booking failed. Please try again.";
                                }

                                $bookingStmt->close();
                            }
                        }
                    }
                }
            }
        }
    }
}

// Get customer's bookings
$myBookingsStmt = $conn->prepare(
    "SELECT b.id, b.check_in, b.check_out,
            b.guests, b.total_price, b.status,
            r.room_type, r.room_number
     FROM bookings b
     JOIN rooms r ON b.room_id = r.id
     WHERE b.user_id = ?
     ORDER BY b.created_at DESC"
);

if (!$myBookingsStmt) {
    die("Unable to load your bookings.");
}

$myBookingsStmt->bind_param("i", $user_id);
$myBookingsStmt->execute();

$myBookings = $myBookingsStmt->get_result();

require_once __DIR__ . '/../includes/header.php';
?>

<main class="booking-page">

    <div class="booking-heading">
        <span>ROYAL HOTEL</span>
        <h1>Book Your Stay</h1>
        <p>Choose your room and enjoy a comfortable stay.</p>
    </div>

    <div class="booking-container">

        <?php if ($error): ?>
            <div class="booking-alert booking-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="booking-alert booking-success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="booking.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
            >

            <h2>Guest Information</h2>

            <div class="customer-info">
                <strong>Full Name:</strong>
                <?= htmlspecialchars($customer['full_name'] ?? '') ?><br>

                <strong>Email:</strong>
                <?= htmlspecialchars($customer['email'] ?? '') ?><br>

                <strong>Phone:</strong>
                <?= htmlspecialchars($customer['phone'] ?? '') ?>
            </div>

            <h2>Booking Details</h2>

            <div class="booking-fields">

                <div class="booking-field">
                    <label>Check-in Date</label>
                    <input
                        type="date"
                        name="check_in"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($_POST['check_in'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="booking-field">
                    <label>Check-out Date</label>
                    <input
                        type="date"
                        name="check_out"
                        min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                        value="<?= htmlspecialchars($_POST['check_out'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="booking-field">
                    <label>Number of Guests</label>
                    <input
                        type="number"
                        name="guests"
                        min="1"
                        value="<?= htmlspecialchars($_POST['guests'] ?? '1') ?>"
                        required
                    >
                </div>

            </div>

            <h2>Select Your Room</h2>

            <div class="room-grid">

                <?php if ($roomsResult->num_rows > 0): ?>

                    <?php while ($room = $roomsResult->fetch_assoc()): ?>

                        <label class="room-option">

                            <?php
                            $roomImage = '../assets/images/' . $room['image'];
                            ?>

                            <img
                                src="<?= htmlspecialchars($roomImage) ?>"
                                alt="<?= htmlspecialchars($room['room_type']) ?>"
                            >

                            <div class="room-content">

                                <input
                                    type="radio"
                                    class="room-radio"
                                    name="room_id"
                                    value="<?= (int)$room['id'] ?>"
                                    <?= (
                                        isset($_POST['room_id']) &&
                                        (int)$_POST['room_id'] === (int)$room['id']
                                    ) ? 'checked' : '' ?>
                                    required
                                >

                                <h3>
                                    <?= htmlspecialchars($room['room_type']) ?>
                                </h3>

                                <div class="room-price">
                                    $<?= number_format((float)$room['price'], 2) ?>
                                    <small>/ Night</small>
                                </div>

                                <p>
                                    Room Number:
                                    <?= htmlspecialchars($room['room_number']) ?>
                                </p>

                                <p>
                                    Capacity:
                                    <?= (int)$room['capacity'] ?> Guests
                                </p>

                                <p>
                                    <?= htmlspecialchars($room['description'] ?? '') ?>
                                </p>

                            </div>

                        </label>

                    <?php endwhile; ?>

                <?php else: ?>

                    <p>No available rooms at the moment.</p>

                <?php endif; ?>

            </div>

            <?php if ($roomsResult->num_rows > 0): ?>
                <button type="submit" class="booking-submit">
                    Confirm Booking
                </button>
            <?php endif; ?>

        </form>

        <!-- CUSTOMER BOOKING HISTORY -->
        <div class="my-bookings">

            <h2>My Bookings</h2>

            <?php if ($myBookings->num_rows > 0): ?>

                <div class="booking-table-wrapper">

                    <table class="booking-table">

                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>Room</th>
                                <th>Check-in</th>
                                <th>Check-out</th>
                                <th>Guests</th>
                                <th>Total Price</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php while ($booking = $myBookings->fetch_assoc()): ?>

                                <tr>
                                    <td>#<?= (int)$booking['id'] ?></td>

                                    <td>
                                        <?= htmlspecialchars($booking['room_type']) ?>
                                        (<?= htmlspecialchars($booking['room_number']) ?>)
                                    </td>

                                    <td><?= htmlspecialchars($booking['check_in']) ?></td>

                                    <td><?= htmlspecialchars($booking['check_out']) ?></td>

                                    <td><?= (int)$booking['guests'] ?></td>

                                    <td>
                                        $<?= number_format((float)$booking['total_price'], 2) ?>
                                    </td>

                                    <td>
                                        <span class="status status-<?= htmlspecialchars($booking['status']) ?>">
                                            <?= htmlspecialchars(ucfirst($booking['status'])) ?>
                                        </span>
                                    </td>
                                </tr>

                            <?php endwhile; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <p>You have not made any bookings yet.</p>

            <?php endif; ?>

        </div>

    </div>

</main>

<?php
$myBookingsStmt->close();

require_once __DIR__ . '/../includes/footer.php';
?>
