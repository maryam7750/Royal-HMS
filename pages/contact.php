
<?php
require_once __DIR__ . '/../config/session.php';

require_once __DIR__ . '/../config/db.php';

$error = "";

$full_name = "";
$email = "";
$subject = "";
$message = "";

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Success message after redirect
if (isset($_SESSION['contact_success'])) {
    $success = $_SESSION['contact_success'];
    unset($_SESSION['contact_success']);
} else {
    $success = "";
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    $csrf_token = $_POST['csrf_token'] ?? '';

    // Check CSRF Token
    if (
        empty($csrf_token) ||
        !hash_equals($_SESSION['csrf_token'], $csrf_token)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    }

    // Input validation
    elseif (
        $full_name === '' ||
        $email === '' ||
        $subject === '' ||
        $message === ''
    ) {
        $error = "Please fill in all fields.";
    }

    elseif (
        (function_exists('mb_strlen') ? mb_strlen($full_name) : strlen($full_name)) < 2 ||
        (function_exists('mb_strlen') ? mb_strlen($full_name) : strlen($full_name)) > 100
    ) {
        $error = "Full name must be between 2 and 100 characters.";
    }

    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $error = "Please enter a valid email address.";
    }

    elseif (
        (function_exists('mb_strlen') ? mb_strlen($subject) : strlen($subject)) < 3 ||
        (function_exists('mb_strlen') ? mb_strlen($subject) : strlen($subject)) > 150
    ) {
        $error = "Subject must be between 3 and 150 characters.";
    }

    elseif (
        (function_exists('mb_strlen') ? mb_strlen($message) : strlen($message)) < 10 ||
        (function_exists('mb_strlen') ? mb_strlen($message) : strlen($message)) > 2000
    ) {
        $error = "Message must be between 10 and 2000 characters.";
    }

    else {

        $stmt = $conn->prepare(
            "INSERT INTO contact_messages
            (full_name, email, subject, message, status)
            VALUES (?, ?, ?, ?, 'unread')"
        );

        if ($stmt) {

            $stmt->bind_param(
                "ssss",
                $full_name,
                $email,
                $subject,
                $message
            );

            if ($stmt->execute()) {

                $_SESSION['contact_success'] =
                    "Your message has been sent successfully!";

                // Generate a new CSRF token
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $stmt->close();

                // POST-Redirect-GET
                header("Location: contact.php");
                exit;

            } else {
                $error = "Something went wrong. Please try again.";
            }

            $stmt->close();

        } else {
            $error = "Unable to process your message. Please try again.";
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="contact-page">

    <section class="contact-hero">
        <span>CONTACT ROYAL HOTEL</span>
        <h1>Get In <strong>Touch</strong></h1>
        <p>
            We are always happy to hear from you.
            Send us your questions or feedback.
        </p>
    </section>

    <section class="contact-container">

        <div class="contact-info">

            <span class="contact-small-title">CONTACT INFORMATION</span>
            <h2>Let's Talk</h2>

            <p>
                Our team is ready to assist you with your questions
                and reservations.
            </p>

            <div class="contact-item">
                <div class="contact-icon">⌖</div>
                <div>
                    <h4>Our Location</h4>
                    <p>Mogadishu, Somalia</p>
                </div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">☎</div>
                <div>
                    <h4>Phone</h4>
                    <p>Contact Royal Hotel</p>
                </div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">✉</div>
                <div>
                    <h4>Email</h4>
                    <p>info@royalhotel.com</p>
                </div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">◷</div>
                <div>
                    <h4>Working Hours</h4>
                    <p>Available 24 Hours</p>
                </div>
            </div>

        </div>

        <div class="contact-form-box">

            <span class="contact-small-title">SEND US A MESSAGE</span>
            <h2>Send a Message</h2>

            <p>
                Complete the form below and we will get back to you.
            </p>

            <?php if ($success): ?>
                <div class="contact-alert success">
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="contact-alert error">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="contact.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <div class="contact-field">
                    <label>Full Name</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Your full name"
                        value="<?php echo htmlspecialchars($full_name); ?>"
                        minlength="2"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="contact-field">
                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Your email address"
                        value="<?php echo htmlspecialchars($email); ?>"
                        maxlength="255"
                        required
                    >
                </div>

                <div class="contact-field">
                    <label>Subject</label>

                    <input
                        type="text"
                        name="subject"
                        placeholder="Message subject"
                        value="<?php echo htmlspecialchars($subject); ?>"
                        minlength="3"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="contact-field">
                    <label>Your Message</label>

                    <textarea
                        name="message"
                        rows="5"
                        placeholder="Write your message..."
                        minlength="10"
                        maxlength="2000"
                        required
                    ><?php echo htmlspecialchars($message); ?></textarea>
                </div>

                <button type="submit" class="contact-submit">
                    Send Message →
                </button>

            </form>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
