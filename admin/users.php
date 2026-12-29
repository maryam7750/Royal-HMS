
<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// ADMIN ACCESS PROTECTION
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$error = "";
$success = "";

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// PROFILE PICTURE UPLOAD FUNCTION
function uploadProfilePicture($file)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, "Profile picture upload failed."];
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        return [null, "Profile picture must not exceed 2MB."];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        return [null, "Only JPG, PNG and WEBP images are allowed."];
    }

    $directory = __DIR__ . '/../assets/images/profiles/';

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true)) {
            return [null, "Could not create profile picture folder."];
        }
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($file['tmp_name'], $directory . $filename)) {
        return [null, "Could not save profile picture."];
    }

    return [$filename, null];
}

// DELETE OLD PROFILE PICTURE
function deleteProfilePicture($filename)
{
    if (empty($filename)) {
        return;
    }

    $path = __DIR__ . '/../assets/images/profiles/' . basename($filename);

    if (is_file($path)) {
        unlink($path);
    }
}

// CHECK CSRF
function validCSRF()
{
    return isset($_POST['csrf_token']) &&
        hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

// ADD USER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {

    if (!validCSRF()) {
        $error = "Invalid request. Please try again.";
    } else {

        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $sex = $_POST['sex'] ?? '';
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? '';
        $status = $_POST['status'] ?? '';

        $full_name = $first_name . ' ' . $last_name;

        if (
            $first_name === '' ||
            $last_name === '' ||
            $username === '' ||
            $email === '' ||
            $password === ''
        ) {
            $error = "Please fill in all required fields.";

        } elseif (
            !in_array($sex, ['Male', 'Female'], true) ||
            !in_array($role, ['admin', 'customer'], true) ||
            !in_array($status, ['active', 'not active'], true)
        ) {
            $error = "Please select valid user information.";

        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($username) > 50 ||
            strlen($first_name) > 50 ||
            strlen($last_name) > 50 ||
            strlen($email) > 100 ||
            strlen($phone) > 20
        ) {
            $error = "Please enter valid user information.";

        } elseif (strlen($password) < 6) {
            $error = "Password must contain at least 6 characters.";

        } else {

            // CHECK DUPLICATE EMAIL OR USERNAME
            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1"
            );

            $check->bind_param("ss", $email, $username);
            $check->execute();

            $duplicate = $check->get_result()->num_rows > 0;
            $check->close();

            if ($duplicate) {
                $error = "Email or username already exists.";

            } else {

                [$picture, $uploadError] = uploadProfilePicture(
                    $_FILES['profile_picture'] ?? null
                );

                if ($uploadError) {
                    $error = $uploadError;

                } else {

                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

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
                        $hashedPassword,
                        $phone,
                        $picture,
                        $role,
                        $status
                    );

                    if ($stmt->execute()) {
                        $success = "User added successfully.";
                    } else {
                        deleteProfilePicture($picture);
                        $error = "User could not be added. Email or username may already exist.";
                    }

                    $stmt->close();
                }
            }
        }
    }
}

// UPDATE USER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {

    if (!validCSRF()) {
        $error = "Invalid request. Please try again.";
    } else {

        $user_id = (int) ($_POST['user_id'] ?? 0);

        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $sex = $_POST['sex'] ?? '';
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? '';
        $status = $_POST['status'] ?? '';

        $full_name = $first_name . ' ' . $last_name;

        if (
            $user_id <= 0 ||
            $first_name === '' ||
            $last_name === '' ||
            $username === '' ||
            $email === ''
        ) {
            $error = "Please fill in all required fields.";

        } elseif (
            !in_array($sex, ['Male', 'Female'], true) ||
            !in_array($role, ['admin', 'customer'], true) ||
            !in_array($status, ['active', 'not active'], true)
        ) {
            $error = "Please select valid user information.";

        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($username) > 50 ||
            strlen($first_name) > 50 ||
            strlen($last_name) > 50 ||
            strlen($email) > 100 ||
            strlen($phone) > 20
        ) {
            $error = "Please enter valid user information.";

        } elseif (
            $user_id === (int) $_SESSION['user_id'] &&
            ($role !== 'admin' || $status !== 'active')
        ) {
            $error = "You cannot change your own role or deactivate your account.";

        } else {

            // CHECK USER EXISTS
            $oldStmt = $conn->prepare(
                "SELECT profile_picture FROM users WHERE id = ? LIMIT 1"
            );

            $oldStmt->bind_param("i", $user_id);
            $oldStmt->execute();

            $oldUser = $oldStmt->get_result()->fetch_assoc();
            $oldStmt->close();

            if (!$oldUser) {
                $error = "User not found.";

            } else {

                // CHECK DUPLICATE EMAIL OR USERNAME
                $check = $conn->prepare(
                    "SELECT id FROM users
                     WHERE (email = ? OR username = ?)
                     AND id != ?
                     LIMIT 1"
                );

                $check->bind_param("ssi", $email, $username, $user_id);
                $check->execute();

                $duplicate = $check->get_result()->num_rows > 0;
                $check->close();

                if ($duplicate) {
                    $error = "Email or username already belongs to another user.";

                } else {

                    [$newPicture, $uploadError] = uploadProfilePicture(
                        $_FILES['profile_picture'] ?? null
                    );

                    if ($uploadError) {
                        $error = $uploadError;

                    } else {

                        $picture = $newPicture ?? $oldUser['profile_picture'];

                        $update = $conn->prepare(
                            "UPDATE users
                             SET full_name = ?,
                                 first_name = ?,
                                 last_name = ?,
                                 sex = ?,
                                 username = ?,
                                 email = ?,
                                 phone = ?,
                                 profile_picture = ?,
                                 role = ?,
                                 status = ?
                             WHERE id = ?"
                        );

                        $update->bind_param(
                            "ssssssssssi",
                            $full_name,
                            $first_name,
                            $last_name,
                            $sex,
                            $username,
                            $email,
                            $phone,
                            $picture,
                            $role,
                            $status,
                            $user_id
                        );

                        if ($update->execute()) {

                            if ($newPicture !== null) {
                                deleteProfilePicture($oldUser['profile_picture']);
                            }

                            $success = "User updated successfully.";

                        } else {

                            if ($newPicture !== null) {
                                deleteProfilePicture($newPicture);
                            }

                            $error = "User update failed.";
                        }

                        $update->close();
                    }
                }
            }
        }
    }
}

// DELETE USER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {

    if (!validCSRF()) {
        $error = "Invalid request. Please try again.";
    } else {

        $user_id = (int) ($_POST['user_id'] ?? 0);

        if ($user_id <= 0) {
            $error = "Invalid user.";

        } elseif ($user_id === (int) $_SESSION['user_id']) {
            $error = "You cannot delete your own account.";

        } else {

            // CHECK USER BOOKINGS
            $check = $conn->prepare(
                "SELECT COUNT(*) AS total FROM bookings WHERE user_id = ?"
            );

            $check->bind_param("i", $user_id);
            $check->execute();

            $bookingCount = (int) $check->get_result()->fetch_assoc()['total'];
            $check->close();

            if ($bookingCount > 0) {
                $error = "This user has bookings and cannot be deleted.";

            } else {

                $pictureStmt = $conn->prepare(
                    "SELECT profile_picture FROM users WHERE id = ?"
                );

                $pictureStmt->bind_param("i", $user_id);
                $pictureStmt->execute();

                $userData = $pictureStmt->get_result()->fetch_assoc();
                $pictureStmt->close();

                if (!$userData) {
                    $error = "User not found.";

                } else {

                    $delete = $conn->prepare(
                        "DELETE FROM users WHERE id = ?"
                    );

                    $delete->bind_param("i", $user_id);

                    if ($delete->execute() && $delete->affected_rows > 0) {
                        deleteProfilePicture($userData['profile_picture']);
                        $success = "User deleted successfully.";
                    } else {
                        $error = "User could not be deleted.";
                    }

                    $delete->close();
                }
            }
        }
    }
}

// SEARCH USERS
$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $conn->prepare(
        "SELECT id, full_name, first_name, last_name, sex,
                username, email, phone, profile_picture,
                role, status, created_at
         FROM users
         WHERE full_name LIKE ?
            OR first_name LIKE ?
            OR last_name LIKE ?
            OR username LIKE ?
            OR email LIKE ?
         ORDER BY id DESC"
    );

    $keyword = "%$search%";

    $stmt->bind_param(
        "sssss",
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );

    $stmt->execute();
    $users = $stmt->get_result();

} else {

    $users = $conn->query(
        "SELECT id, full_name, first_name, last_name, sex,
                username, email, phone, profile_picture,
                role, status, created_at
         FROM users
         ORDER BY id DESC"
    );
}

// EDIT USER DATA
$editUser = null;

if (isset($_GET['edit'])) {

    $edit_id = (int) $_GET['edit'];

    $editStmt = $conn->prepare(
        "SELECT id, full_name, first_name, last_name, sex,
                username, email, phone, profile_picture, role, status
         FROM users
         WHERE id = ?"
    );

    $editStmt->bind_param("i", $edit_id);
    $editStmt->execute();

    $editUser = $editStmt->get_result()->fetch_assoc();
    $editStmt->close();

    // Support older accounts with empty first/last name
    if ($editUser) {
        if (empty($editUser['first_name']) && !empty($editUser['full_name'])) {
            $parts = explode(' ', $editUser['full_name'], 2);
            $editUser['first_name'] = $parts[0];
            $editUser['last_name'] = $parts[1] ?? '';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Users | Royal HMS</title>

<link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="admin-users-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-wrapper">

<aside class="sidebar">

    <h2>ROYAL HMS</h2>

    <p>ADMIN MENU</p>

    <a href="dashboard.php">Dashboard</a>
    <a href="users.php" class="active">Users</a>
    <a href="rooms.php">Rooms</a>
    <a href="bookings.php">Bookings</a>
    <a href="payments.php">Payments</a>
    <a href="reports.php">Reports</a>
    <a href="../logout.php">Logout</a>

</aside>

<main class="main-content">

    <div class="topbar">
        <h1>Users Management</h1>

        <div class="admin-name">
            <?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="alert success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>


    <!-- ADD USER FORM -->

    <section class="content-box">

        <h2>Add New User</h2>

        <form method="POST" action="users.php" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="form-grid">

                <div class="form-group">
                    <label>First Name *</label>
                    <input type="text" name="first_name" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Last Name *</label>
                    <input type="text" name="last_name" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Sex *</label>
                    <select name="sex" required>
                        <option value="">Select Sex</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Username *</label>
                    <input type="text" name="username" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Email Address *</label>
                    <input type="email" name="email" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" maxlength="20">
                </div>

                <div class="form-group">
                    <label>Password *</label>
                    <input type="password" name="password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label>User Role *</label>
                    <select name="role" required>
                        <option value="customer">Customer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Account Status *</label>
                    <select name="status" required>
                        <option value="active">Active</option>
                        <option value="not active">Not Active</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Profile Picture</label>
                    <input type="file" name="profile_picture"
                           accept=".jpg,.jpeg,.png,.webp">
                </div>

            </div>

            <button type="submit" name="add_user" class="add-btn">
                Add User
            </button>

        </form>

    </section>


    <!-- EDIT USER FORM -->

    <?php if ($editUser): ?>

    <section class="content-box">

        <h2>Edit User</h2>

        <form method="POST" action="users.php?edit=<?= (int) $editUser['id'] ?>"
              enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="user_id"
                   value="<?= (int) $editUser['id'] ?>">

            <div class="form-grid">

                <div class="form-group">
                    <label>First Name *</label>
                    <input type="text" name="first_name"
                           value="<?= htmlspecialchars($editUser['first_name'] ?? '') ?>"
                           maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Last Name *</label>
                    <input type="text" name="last_name"
                           value="<?= htmlspecialchars($editUser['last_name'] ?? '') ?>"
                           maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Sex *</label>
                    <select name="sex" required>
                        <option value="">Select Sex</option>
                        <option value="Male" <?= ($editUser['sex'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($editUser['sex'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Username *</label>
                    <input type="text" name="username"
                           value="<?= htmlspecialchars($editUser['username'] ?? '') ?>"
                           maxlength="50" required>
                </div>

                <div class="form-group">
                    <label>Email Address *</label>
                    <input type="email" name="email"
                           value="<?= htmlspecialchars($editUser['email']) ?>"
                           maxlength="100" required>
                </div>

                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone"
                           value="<?= htmlspecialchars($editUser['phone'] ?? '') ?>"
                           maxlength="20">
                </div>

                <div class="form-group">
                    <label>User Role *</label>
                    <select name="role" required>
                        <option value="customer" <?= $editUser['role'] === 'customer' ? 'selected' : '' ?>>Customer</option>
                        <option value="admin" <?= $editUser['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Account Status *</label>
                    <select name="status" required>
                        <option value="active" <?= $editUser['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="not active" <?= $editUser['status'] === 'not active' ? 'selected' : '' ?>>Not Active</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Change Profile Picture</label>
                    <input type="file" name="profile_picture"
                           accept=".jpg,.jpeg,.png,.webp">

                    <?php if (!empty($editUser['profile_picture'])): ?>
                        <div class="current-picture">
                            <img src="../assets/images/profiles/<?= rawurlencode(basename($editUser['profile_picture'])) ?>"
                                 alt="Current profile picture">
                        </div>
                    <?php endif; ?>
                </div>

            </div>

            <button type="submit" name="update_user" class="update-btn">
                Update User
            </button>

            <a href="users.php" class="cancel-btn">Cancel</a>

        </form>

    </section>

    <?php endif; ?>


    <!-- USERS TABLE -->

    <section class="content-box">

        <h2>All Users</h2>

        <form method="GET" class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search by name, username or email..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <button type="submit" class="search-btn">
                Search
            </button>

        </form>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Picture</th>
                        <th>Full Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($users && $users->num_rows > 0): ?>

                    <?php while ($user = $users->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int) $user['id'] ?></td>

                        <td>
                            <?php if (!empty($user['profile_picture'])): ?>
                                <img class="profile-img"
                                     src="../assets/images/profiles/<?= rawurlencode(basename($user['profile_picture'])) ?>"
                                     alt="Profile picture">
                            <?php else: ?>
                                <div class="no-picture">
                                    <?= strtoupper(substr($user['first_name'] ?: $user['full_name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['full_name']
                            ) ?>
                        </td>

                        <td><?= htmlspecialchars($user['username'] ?? 'N/A') ?></td>

                        <td><?= htmlspecialchars($user['email']) ?></td>

                        <td><?= htmlspecialchars($user['phone'] ?? 'N/A') ?></td>

                        <td>
                            <span class="role role-<?= htmlspecialchars($user['role']) ?>">
                                <?= htmlspecialchars($user['role']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="status status-<?= $user['status'] === 'active' ? 'active' : 'not-active' ?>">
                                <?= htmlspecialchars($user['status']) ?>
                            </span>
                        </td>

                        <td><?= htmlspecialchars($user['created_at']) ?></td>

                        <td>

                            <div class="actions">

                                <a href="users.php?edit=<?= (int) $user['id'] ?>"
                                   class="btn edit-btn">
                                    Edit
                                </a>

                                <?php if ((int) $user['id'] !== (int) $_SESSION['user_id']): ?>

                                <form method="POST" action="users.php"
                                      onsubmit="return confirm('Are you sure you want to delete this user?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="user_id"
                                           value="<?= (int) $user['id'] ?>">

                                    <button type="submit" name="delete_user"
                                            class="btn delete-btn">
                                        Delete
                                    </button>

                                </form>

                                <?php endif; ?>

                            </div>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="10">No users found.</td>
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
