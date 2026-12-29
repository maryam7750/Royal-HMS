
<?php

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/db.php';

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $sex = $_POST['sex'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    // Basic validation
    if (
        empty($first_name) || empty($last_name) ||
        empty($sex) || empty($username) ||
        empty($email) || empty($phone) ||
        empty($password)
    ) {
        $error = "Please fill in all required fields.";

    } elseif (!in_array($sex, ['Male', 'Female'], true)) {
        $error = "Please select a valid sex.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";

    } elseif (strlen($username) > 50) {
        $error = "Username must not exceed 50 characters.";

    } else {

        // Check duplicate email or username
        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ? OR username = ?"
        );

        $check->bind_param("ss", $email, $username);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $error = "Email or username already exists.";

        } else {

            // Profile picture upload
            $profile_picture = null;

            if (
                isset($_FILES['profile_picture']) &&
                $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
                    $error = "Profile picture upload failed.";

                } elseif ($_FILES['profile_picture']['size'] > 2 * 1024 * 1024) {
                    $error = "Image size must not exceed 2MB.";

                } else {

                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($_FILES['profile_picture']['tmp_name']);

                    $allowed_types = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    if (!isset($allowed_types[$mime])) {
                        $error = "Only JPG, PNG and WEBP images are allowed.";

                    } else {

                        $upload_dir = __DIR__ . '/assets/images/profiles/';

                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }

                        $file_name = bin2hex(random_bytes(16)) . '.' . $allowed_types[$mime];

                        if (move_uploaded_file(
                            $_FILES['profile_picture']['tmp_name'],
                            $upload_dir . $file_name
                        )) {
                            $profile_picture = $file_name;
                        } else {
                            $error = "Could not save profile picture.";
                        }
                    }
                }
            }

            if (empty($error)) {

                $full_name = $first_name . " " . $last_name;
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $role = "customer";
                $status = "active";

                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (full_name, first_name, last_name, sex, email,
                     username, password, phone, profile_picture, role, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "sssssssssss",
                    $full_name,
                    $first_name,
                    $last_name,
                    $sex,
                    $email,
                    $username,
                    $hashed_password,
                    $phone,
                    $profile_picture,
                    $role,
                    $status
                );

                if ($stmt->execute()) {
                    $success = "Registration successful! You can now login.";
                } else {
                    if ($profile_picture !== null) {
                        @unlink(__DIR__ . '/assets/images/profiles/' . $profile_picture);
                    }
                    $error = "Registration failed. Please try again.";
                }

                $stmt->close();
            }
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register | Royal HMS</title>

<link rel="stylesheet" href="assets/css/style.css">

</head>

<body class="register-page">

<div class="register-box">

    <h1>Create Account</h1>
    <p class="subtitle">Join Royal HMS today</p>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <label>First Name</label>
        <input type="text" name="first_name" maxlength="50"
               placeholder="Enter first name" required>

        <label>Last Name</label>
        <input type="text" name="last_name" maxlength="50"
               placeholder="Enter last name" required>

        <label>Sex</label>
        <select name="sex" required>
            <option value="">Select Sex</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
        </select>

        <label>Username</label>
        <input type="text" name="username" maxlength="50"
               placeholder="Choose username" required>

        <label>Email Address</label>
        <input type="email" name="email" maxlength="100"
               placeholder="example@gmail.com" required>

        <label>Phone Number</label>
        <input type="tel" name="phone" maxlength="20"
               placeholder="Enter phone number" required>

        <label>Profile Picture</label>
        <input type="file" name="profile_picture"
               accept=".jpg,.jpeg,.png,.webp">

        <label>Password</label>
        <input type="password" name="password"
               placeholder="Minimum 6 characters" required>

        <button type="submit">Create Account</button>

    </form>

    <div class="login-link">
        Already have an account?
        <a href="login.php">Login</a>
    </div>

</div>

</body>
</html>
