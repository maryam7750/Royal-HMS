
<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../config/db.php';

// Get all rooms
$roomsQuery = "SELECT * FROM rooms ORDER BY id DESC";
$roomsResult = $conn->query($roomsQuery);

// Get selected room details on the same page
$selectedRoom = null;

if (isset($_GET['id'])) {
    $roomId = (int) $_GET['id'];

    $stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $roomId);
    $stmt->execute();

    $selectedRoom = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
?>

<main class="rooms-page">

    <section class="rooms-hero">
        <h1>Our Rooms</h1>
        <p>Explore our available rooms and find your perfect stay.</p>
    </section>

    <section class="rooms-container">

        <h2>Available Rooms</h2>

        <div class="rooms-grid">

            <?php if ($roomsResult && $roomsResult->num_rows > 0): ?>

                <?php while ($room = $roomsResult->fetch_assoc()): ?>

                    <div class="room-card">

                        <img
                            src="../assets/images/<?php echo htmlspecialchars($room['image']); ?>"
                            alt="Room <?php echo htmlspecialchars($room['room_number']); ?>"
                        >

                        <div class="room-info">

                            <h3>
                                <?php echo htmlspecialchars($room['room_type']); ?>
                            </h3>

                            <p>
                                Room Number:
                                <?php echo htmlspecialchars($room['room_number']); ?>
                            </p>

                            <p>
                                Capacity:
                                <?php echo htmlspecialchars($room['capacity']); ?> Guests
                            </p>

                            <p class="room-price">
                                $<?php echo htmlspecialchars($room['price']); ?> / Night
                            </p>

                            <p>
                                Status:
                                <?php echo htmlspecialchars($room['status']); ?>
                            </p>

                            <a href="rooms.php?id=<?php echo (int)$room['id']; ?>">
                                View Details
                            </a>

                            <?php if ($room['status'] === 'available'): ?>
                                <a href="booking.php">Book Now</a>
                            <?php endif; ?>

                        </div>
                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <p>No rooms available at the moment.</p>

            <?php endif; ?>

        </div>
    </section>

    <?php if ($selectedRoom): ?>

        <section class="room-details">

            <h2>Room Details</h2>

            <img
                src="../assets/images/<?php echo htmlspecialchars($selectedRoom['image']); ?>"
                alt="Selected Room"
            >

            <h3>
                <?php echo htmlspecialchars($selectedRoom['room_type']); ?>
            </h3>

            <p>
                Room Number:
                <?php echo htmlspecialchars($selectedRoom['room_number']); ?>
            </p>

            <p>
                Price:
                $<?php echo htmlspecialchars($selectedRoom['price']); ?> / Night
            </p>

            <p>
                Capacity:
                <?php echo htmlspecialchars($selectedRoom['capacity']); ?> Guests
            </p>

            <p>
                Description:
                <?php echo htmlspecialchars($selectedRoom['description']); ?>
            </p>

            <p>
                Status:
                <?php echo htmlspecialchars($selectedRoom['status']); ?>
            </p>

            <?php if ($selectedRoom['status'] === 'available'): ?>
                <a href="booking.php">Book This Room</a>
            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
