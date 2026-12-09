<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$success = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $table_id = (int) $_POST['table_id'];
    $date = $_POST['reservation_date'];
    $time = $_POST['reservation_time'];
    $guests = (int) $_POST['guests'];
    $user_id = $_SESSION['user_id'];

    if (empty($table_id) || empty($date) || empty($time) || $guests < 1) {
        $errors[] = "Please fill all fields correctly.";
    } else {
        $stmt = $conn->prepare("INSERT INTO reservations (user_id, table_id, reservation_date, reservation_time, guests) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iissi", $user_id, $table_id, $date, $time, $guests);
        if ($stmt->execute()) {
            $success = "Table reservation request submitted! We'll confirm shortly.";
        } else {
            $errors[] = "Failed to reserve table. Please try again.";
        }
        $stmt->close();
    }
}

$page_title = "Reservation";
include 'includes/header.php';

$tables = $conn->query("SELECT * FROM restaurant_tables WHERE status='available' ORDER BY table_number");
?>

<section class="section">
    <div class="container">
        <h2 class="section-title">Book a Table</h2>

        <div class="form-wrapper">
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endforeach; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Select Table</label>
                    <select name="table_id" required>
                        <?php while ($t = $tables->fetch_assoc()): ?>
                            <option value="<?php echo $t['table_id']; ?>">
                                Table #<?php echo $t['table_number']; ?> (Capacity: <?php echo $t['capacity']; ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="reservation_date" min="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label>Time</label>
                    <input type="time" name="reservation_time" required>
                </div>
                <div class="form-group">
                    <label>Number of Guests</label>
                    <input type="number" name="guests" min="1" max="20" required>
                </div>
                <button type="submit" class="btn" style="width:100%;">Reserve Table</button>
            </form>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
