
<?php
require_once __DIR__ . '/config/session.php';
include __DIR__ . '/includes/header.php';
?>

<main>

    <section class="hero">
        <div class="hero-content">
            <span class="hero-subtitle">WELCOME TO ROYAL HOTEL</span>

            <h1>Experience Luxury<br>
                <span>Like Never Before</span>
            </h1>

            <p>
                Discover comfort, elegance and exceptional hospitality.
                Your perfect stay begins here.
            </p>

            <div class="hero-buttons">
                <a href="pages/rooms.php" class="hero-primary">
                    Explore Rooms
                </a>

                <a href="pages/booking.php" class="hero-secondary">
                    Book Your Stay
                </a>
            </div>
        </div>
    </section>

    <!-- SERVICES SECTION -->
    <section class="services">

        <span class="services-subtitle">OUR SERVICES</span>

        <h2>Enjoy Our Premium Services</h2>

        <p class="services-description">
            We provide everything you need for a comfortable and relaxing stay.
        </p>

        <div class="services-container">

            <div class="service-card">
                <div class="service-icon">📶</div>
                <h3>Free Wi-Fi</h3>
                <p>Stay connected with high-speed internet during your stay.</p>
            </div>

            <div class="service-card">
                <div class="service-icon">🍽️</div>
                <h3>Restaurant</h3>
                <p>Enjoy delicious meals in a comfortable dining environment.</p>
            </div>

            <div class="service-card">
                <div class="service-icon">🛎️</div>
                <h3>Room Service</h3>
                <p>Enjoy convenient service and comfort directly in your room.</p>
            </div>

            <div class="service-card">
                <div class="service-icon">🏊</div>
                <h3>Swimming Pool</h3>
                <p>Relax and enjoy a refreshing swimming experience.</p>
            </div>

        </div>

    </section>

</main>

<?php include 'includes/footer.php'; ?>

</body>
</html>
