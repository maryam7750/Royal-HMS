
<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/theme.php';
require_once __DIR__ . '/../config/db.php';

// Allow admin only
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Upload room image
function uploadRoomImage($file, &$error) {

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Image upload failed.";
        return false;
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        $error = "Image size must not exceed 5MB.";
        return false;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedTypes[$mime])) {
        $error = "Only JPG, PNG and WEBP images are allowed.";
        return false;
    }

    $uploadDirectory = __DIR__ . '/../assets/images/';

    if (!is_dir($uploadDirectory)) {
        mkdir($uploadDirectory, 0755, true);
    }

    $imageName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];

    if (!move_uploaded_file(
        $file['tmp_name'],
        $uploadDirectory . $imageName
    )) {
        $error = "Unable to save room image.";
        return false;
    }

    return $imageName;
}

// Handle Add, Update and Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request.");
    }

    $action = $_POST['action'] ?? '';

    // ADD ROOM
    if ($action === 'add') {

        $room_number = trim($_POST['room_number'] ?? '');
        $room_type = trim($_POST['room_type'] ?? '');
        $price = $_POST['price'] ?? '';
        $capacity = $_POST['capacity'] ?? '';
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'available';

        if (
            $room_number === '' ||
            $room_type === '' ||
            $description === '' ||
            !is_numeric($price) ||
            !is_numeric($capacity) ||
            (float)$price <= 0 ||
            (int)$capacity <= 0 ||
            !in_array($status, ['available', 'occupied', 'maintenance'], true)
        ) {
            $error = "Please enter valid room information.";
        } else {

            $check = $conn->prepare(
                "SELECT id FROM rooms WHERE room_number = ?"
            );
            $check->bind_param("s", $room_number);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {

                $error = "Room number already exists.";

            } else {

                $image = uploadRoomImage($_FILES['image'] ?? null, $error);

                if ($image === null) {
                    $error = "Please select a room image.";
                }

                if ($image !== false && $image !== null) {

                    $stmt = $conn->prepare(
                        "INSERT INTO rooms
                        (room_number, room_type, price, capacity, description, status, image)
                        VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $price = (float)$price;
                    $capacity = (int)$capacity;

                    $stmt->bind_param(
                        "ssdisss",
                        $room_number,
                        $room_type,
                        $price,
                        $capacity,
                        $description,
                        $status,
                        $image
                    );

                    if ($stmt->execute()) {

                        header("Location: rooms.php?success=added");
                        exit;

                    } else {

                        unlink(__DIR__ . '/../assets/images/' . $image);
                        $error = "Unable to add room.";
                    }

                    $stmt->close();
                }
            }

            $check->close();
        }
    }

    // UPDATE ROOM
    if ($action === 'update') {

        $id = (int)($_POST['id'] ?? 0);
        $room_number = trim($_POST['room_number'] ?? '');
        $room_type = trim($_POST['room_type'] ?? '');
        $price = $_POST['price'] ?? '';
        $capacity = $_POST['capacity'] ?? '';
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? '';

        if (
            $id <= 0 ||
            $room_number === '' ||
            $room_type === '' ||
            $description === '' ||
            !is_numeric($price) ||
            !is_numeric($capacity) ||
            (float)$price <= 0 ||
            (int)$capacity <= 0 ||
            !in_array($status, ['available', 'occupied', 'maintenance'], true)
        ) {
            $error = "Please enter valid room information.";
        } else {

            $check = $conn->prepare(
                "SELECT id FROM rooms
                 WHERE room_number = ? AND id != ?"
            );
            $check->bind_param("si", $room_number, $id);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {

                $error = "Room number already exists.";

            } else {

                $oldStmt = $conn->prepare(
                    "SELECT image FROM rooms WHERE id = ?"
                );
                $oldStmt->bind_param("i", $id);
                $oldStmt->execute();

                $oldRoom = $oldStmt->get_result()->fetch_assoc();
                $oldImage = $oldRoom['image'] ?? '';

                $oldStmt->close();

                if (!$oldRoom) {
                    $error = "Room not found.";
                } else {

                    $newImage = uploadRoomImage(
                        $_FILES['image'] ?? null,
                        $error
                    );

                    if ($newImage !== false) {

                        $price = (float)$price;
                        $capacity = (int)$capacity;

                        if ($newImage !== null) {

                            $stmt = $conn->prepare(
                                "UPDATE rooms
                                 SET room_number = ?,
                                     room_type = ?,
                                     price = ?,
                                     capacity = ?,
                                     description = ?,
                                     status = ?,
                                     image = ?
                                 WHERE id = ?"
                            );

                            $stmt->bind_param(
                                "ssdisssi",
                                $room_number,
                                $room_type,
                                $price,
                                $capacity,
                                $description,
                                $status,
                                $newImage,
                                $id
                            );

                        } else {

                            $stmt = $conn->prepare(
                                "UPDATE rooms
                                 SET room_number = ?,
                                     room_type = ?,
                                     price = ?,
                                     capacity = ?,
                                     description = ?,
                                     status = ?
                                 WHERE id = ?"
                            );

                            $stmt->bind_param(
                                "ssdissi",
                                $room_number,
                                $room_type,
                                $price,
                                $capacity,
                                $description,
                                $status,
                                $id
                            );
                        }

                        if ($stmt->execute()) {

                            if ($newImage !== null && $oldImage !== '') {

                                $oldPath = __DIR__ . '/../assets/images/' . basename($oldImage);

                                if (is_file($oldPath)) {
                                    unlink($oldPath);
                                }
                            }

                            header("Location: rooms.php?success=updated");
                            exit;

                        } else {

                            if ($newImage !== null) {
                                unlink(__DIR__ . '/../assets/images/' . $newImage);
                            }

                            $error = "Unable to update room.";
                        }

                        $stmt->close();
                    }
                }
            }

            $check->close();
        }
    }

    // DELETE ROOM
    if ($action === 'delete') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {

            $error = "Invalid room.";

        } else {

            $check = $conn->prepare(
                "SELECT COUNT(*) AS total
                 FROM bookings
                 WHERE room_id = ?"
            );
            $check->bind_param("i", $id);
            $check->execute();

            $bookingData = $check->get_result()->fetch_assoc();
            $check->close();

            if ($bookingData['total'] > 0) {

                $error = "This room cannot be deleted because it has bookings.";

            } else {

                $imageStmt = $conn->prepare(
                    "SELECT image FROM rooms WHERE id = ?"
                );
                $imageStmt->bind_param("i", $id);
                $imageStmt->execute();

                $roomData = $imageStmt->get_result()->fetch_assoc();
                $imageStmt->close();

                if (!$roomData) {
                    $error = "Room not found.";
                } else {

                    $stmt = $conn->prepare(
                        "DELETE FROM rooms WHERE id = ?"
                    );
                    $stmt->bind_param("i", $id);

                    if ($stmt->execute()) {

                        $imageName = $roomData['image'] ?? '';

                        if ($imageName !== '') {

                            $imagePath = __DIR__ . '/../assets/images/' . basename($imageName);

                            if (is_file($imagePath)) {
                                unlink($imagePath);
                            }
                        }

                        header("Location: rooms.php?success=deleted");
                        exit;

                    } else {

                        $error = "Unable to delete room.";
                    }

                    $stmt->close();
                }
            }
        }
    }
}

// Success messages
if (isset($_GET['success'])) {

    if ($_GET['success'] === 'added') {
        $success = "Room added successfully.";

    } elseif ($_GET['success'] === 'updated') {
        $success = "Room updated successfully.";

    } elseif ($_GET['success'] === 'deleted') {
        $success = "Room deleted successfully.";
    }
}

// Edit selected room
$editRoom = null;

if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();

    $editRoom = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Search rooms
$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $searchValue = "%{$search}%";

    $stmt = $conn->prepare(
        "SELECT * FROM rooms
         WHERE room_number LIKE ?
         OR room_type LIKE ?
         OR status LIKE ?
         ORDER BY id DESC"
    );

    $stmt->bind_param(
        "sss",
        $searchValue,
        $searchValue,
        $searchValue
    );

    $stmt->execute();
    $roomsResult = $stmt->get_result();

} else {

    $roomsResult = $conn->query(
        "SELECT * FROM rooms ORDER BY id DESC"
    );
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rooms Management - Royal HMS</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-rooms-page" data-theme="<?= htmlspecialchars($currentTheme) ?>">

<div class="admin-layout">

    <aside class="sidebar">
        <h2>ROYAL HMS</h2>

        <a href="dashboard.php">Dashboard</a>
        <a href="users.php">Users</a>
        <a href="rooms.php" class="active">Rooms</a>
        <a href="bookings.php">Bookings</a>
        <a href="payments.php">Payments</a>
        <a href="reports.php">Reports</a>
        <a href="../logout.php">Logout</a>
    </aside>

    <main class="main-content">

        <div class="page-header">
            <h1>Rooms Management</h1>
            <p>Manage the rooms displayed on the public website.</p>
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

        <!-- ADD / EDIT FORM -->
        <section class="panel">

            <h2>
                <?php echo $editRoom ? 'Edit Room' : 'Add New Room'; ?>
            </h2>

            <form method="POST"
                  action="rooms.php"
                  enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                <input type="hidden"
                       name="action"
                       value="<?php echo $editRoom ? 'update' : 'add'; ?>">

                <?php if ($editRoom): ?>
                    <input type="hidden"
                           name="id"
                           value="<?php echo (int)$editRoom['id']; ?>">
                <?php endif; ?>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Room Number</label>
                        <input type="text"
                               name="room_number"
                               required
                               value="<?php echo htmlspecialchars($editRoom['room_number'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label>Room Type</label>
                        <input type="text"
                               name="room_type"
                               required
                               value="<?php echo htmlspecialchars($editRoom['room_type'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label>Price Per Night ($)</label>
                        <input type="number"
                               name="price"
                               min="0.01"
                               step="0.01"
                               required
                               value="<?php echo htmlspecialchars($editRoom['price'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label>Capacity (Guests)</label>
                        <input type="number"
                               name="capacity"
                               min="1"
                               required
                               value="<?php echo htmlspecialchars($editRoom['capacity'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label>Room Status</label>

                        <select name="status" required>
                            <?php
                            $statuses = [
                                'available',
                                'occupied',
                                'maintenance'
                            ];

                            $currentStatus = $editRoom['status'] ?? 'available';

                            foreach ($statuses as $statusOption):
                            ?>
                                <option value="<?php echo $statusOption; ?>"
                                    <?php echo $currentStatus === $statusOption ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($statusOption); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label>Room Image</label>

                        <input type="file"
                               name="image"
                               accept=".jpg,.jpeg,.png,.webp"
                               <?php echo $editRoom ? '' : 'required'; ?>>

                        <?php if (!empty($editRoom['image'])): ?>
                            <small>
                                Current image:
                                <?php echo htmlspecialchars($editRoom['image']); ?>
                            </small>
                        <?php endif; ?>
                    </div>

                    <div class="form-group full">
                        <label>Description</label>

                        <textarea name="description" required><?php
                            echo htmlspecialchars($editRoom['description'] ?? '');
                        ?></textarea>
                    </div>

                </div>

                <br>

                <button type="submit" class="primary-btn">
                    <?php echo $editRoom ? 'Update Room' : 'Add Room'; ?>
                </button>

                <?php if ($editRoom): ?>
                    <a href="rooms.php" class="btn cancel-btn">
                        Cancel
                    </a>
                <?php endif; ?>

            </form>
        </section>

        <!-- ROOMS TABLE -->
        <section class="panel">

            <h2>All Rooms</h2>

            <form method="GET"
                  action="rooms.php"
                  class="search-form">

                <input type="text"
                       name="search"
                       placeholder="Search room number, type or status..."
                       value="<?php echo htmlspecialchars($search); ?>">

                <button type="submit" class="primary-btn">
                    Search
                </button>

                <a href="rooms.php" class="btn cancel-btn">
                    Reset
                </a>
            </form>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Room Number</th>
                            <th>Room Type</th>
                            <th>Price</th>
                            <th>Capacity</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($roomsResult && $roomsResult->num_rows > 0): ?>

                        <?php while ($room = $roomsResult->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <?php echo (int)$room['id']; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($room['room_number']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($room['room_type']); ?>
                                </td>

                                <td>
                                    $<?php echo htmlspecialchars($room['price']); ?>
                                </td>

                                <td>
                                    <?php echo (int)$room['capacity']; ?> Guests
                                </td>

                                <td>
                                    <span class="status <?php echo htmlspecialchars($room['status']); ?>">
                                        <?php echo htmlspecialchars($room['status']); ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="actions">

                                        <a class="btn edit-btn"
                                           href="rooms.php?edit=<?php echo (int)$room['id']; ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              action="rooms.php"
                                              onsubmit="return confirm('Are you sure you want to delete this room?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="delete">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?php echo (int)$room['id']; ?>">

                                            <button type="submit" class="delete-btn">
                                                Delete
                                            </button>
                                        </form>

                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-rooms-cell">
                                No rooms found.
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
