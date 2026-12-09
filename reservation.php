<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$user_id = (int) $_SESSION['user_id'];
$success = '';
$errors = [];

// Bookable slots and window
$slot_groups = [
    'Lunch'  => ['fa-sun',  ['12:00', '12:30', '13:00', '13:30', '14:00', '14:30']],
    'Dinner' => ['fa-moon', ['19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00']],
];
$all_slots = array_merge($slot_groups['Lunch'][1], $slot_groups['Dinner'][1]);
$days_ahead = 30;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $table_id = (int) ($_POST['table_id'] ?? 0);
    $date = $_POST['reservation_date'] ?? '';
    $time = $_POST['reservation_time'] ?? '';
    $guests = (int) ($_POST['guests'] ?? 0);

    $d = DateTime::createFromFormat('Y-m-d', $date);
    $today = new DateTime('today');
    $last = (new DateTime('today'))->modify("+$days_ahead days");

    if (!$d || $d->format('Y-m-d') !== $date || $d < $today || $d > $last) {
        $errors[] = "Please choose a date within the next $days_ahead days.";
    }
    if (!in_array($time, $all_slots, true)) {
        $errors[] = "Please choose one of the available time slots.";
    } elseif ($d && $date === date('Y-m-d') && strtotime("$date $time") <= time()) {
        $errors[] = "That time has already passed today. Please pick a later slot.";
    }
    if ($guests < 1 || $guests > 20) {
        $errors[] = "Number of guests must be between 1 and 20.";
    }

    $table = null;
    if ($table_id > 0) {
        $stmt = $conn->prepare("SELECT * FROM restaurant_tables WHERE table_id = ? AND status = 'available'");
        $stmt->bind_param("i", $table_id);
        $stmt->execute();
        $table = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$table) {
        $errors[] = "Please choose a table.";
    } elseif ($guests > $table['capacity']) {
        $errors[] = "Table #{$table['table_number']} seats {$table['capacity']}. Please pick a bigger table.";
    }

    if (empty($errors)) {
        $time_db = $time . ':00';
        $stmt = $conn->prepare("SELECT 1 FROM reservations WHERE table_id = ? AND reservation_date = ? AND reservation_time = ? AND status <> 'cancelled' LIMIT 1");
        $stmt->bind_param("iss", $table_id, $date, $time_db);
        $stmt->execute();
        $taken = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($taken) {
            $errors[] = "Sorry, that table is already booked at this time. Please try another table or slot.";
        } else {
            $stmt = $conn->prepare("INSERT INTO reservations (user_id, table_id, reservation_date, reservation_time, guests) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iissi", $user_id, $table_id, $date, $time_db, $guests);
            if ($stmt->execute()) {
                $success = "Table #{$table['table_number']} requested for " . date('D, d M', strtotime($date)) . " at " . date('h:i A', strtotime($time)) . ". We'll confirm shortly!";
            } else {
                $errors[] = "Failed to reserve table. Please try again.";
            }
            $stmt->close();
        }
    }
}

$page_title = "Reservation";
include 'includes/header.php';

$tables = $conn->query("SELECT * FROM restaurant_tables WHERE status='available' ORDER BY capacity, table_number")->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT r.*, t.table_number FROM reservations r JOIN restaurant_tables t ON t.table_id = r.table_id
                        WHERE r.user_id = ? AND r.reservation_date >= CURDATE() AND r.status <> 'cancelled'
                        ORDER BY r.reservation_date, r.reservation_time LIMIT 5");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$upcoming = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$sel_date = $errors ? ($_POST['reservation_date'] ?? date('Y-m-d')) : date('Y-m-d');
$sel_time = $errors ? ($_POST['reservation_time'] ?? '') : '';
$sel_guests = $errors ? max(1, min(20, (int) ($_POST['guests'] ?? 2))) : 2;
$sel_table = $errors ? (int) ($_POST['table_id'] ?? 0) : 0;
?>

<section class="page-hero">
    <div class="container">
        <div class="crumbs"><a href="index.php">Home</a> <i class="fa-solid fa-chevron-right" style="font-size:.6rem;"></i> Reservation</div>
        <h1><span class="hero-ic"><i class="fa-solid fa-calendar-check"></i></span> Book a Table</h1>
        <p>Pick a day, a time and your favourite spot. We'll keep it ready for you.</p>
    </div>
</section>

<section class="page-body">
    <div class="container">
        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error form-alert"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>
        <?php if ($success): ?>
            <div class="alert alert-success form-alert"><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <form method="POST" id="resvForm" class="resv-layout">
            <div class="glass-card resv-form">
                <div class="resv-step">
                    <h4><span class="n">1</span> Choose a date <button type="button" class="pick-date-btn" id="pickDateBtn"><i class="fa-regular fa-calendar"></i> Other date</button></h4>
                    <div class="date-strip">
                        <?php for ($i = 0; $i < 14; $i++):
                            $ts = strtotime("+$i day"); $val = date('Y-m-d', $ts); ?>
                            <label class="choice">
                                <input type="radio" name="reservation_date" value="<?php echo $val; ?>" <?php echo $val === $sel_date ? 'checked' : ''; ?> required>
                                <span class="date-chip">
                                    <span class="d"><?php echo $i === 0 ? 'Today' : ($i === 1 ? 'Tmrw' : date('D', $ts)); ?></span>
                                    <span class="n"><?php echo date('d', $ts); ?></span>
                                    <span class="m"><?php echo date('M', $ts); ?></span>
                                </span>
                            </label>
                        <?php endfor; ?>
                        <?php $custom_sel = $sel_date > date('Y-m-d', strtotime('+13 day')); ?>
                        <label class="choice custom-date">
                            <input type="radio" name="reservation_date" id="customDateRadio" value="<?php echo $custom_sel ? htmlspecialchars($sel_date) : ''; ?>" <?php echo $custom_sel ? 'checked' : ''; ?>>
                            <span class="date-chip" id="customDateChip">
                                <?php if ($custom_sel): $cts = strtotime($sel_date); ?>
                                    <span class="d"><?php echo date('D', $cts); ?></span><span class="n"><?php echo date('d', $cts); ?></span><span class="m"><?php echo date('M', $cts); ?></span>
                                <?php else: ?>
                                    <span class="d">More</span><span class="n"><i class="fa-regular fa-calendar-plus"></i></span><span class="m">Pick date</span>
                                <?php endif; ?>
                            </span>
                        </label>
                        <input type="date" id="customDateInput" class="sr-date" min="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d', strtotime("+$days_ahead day")); ?>" value="<?php echo $custom_sel ? htmlspecialchars($sel_date) : ''; ?>" aria-label="Pick any date" tabindex="-1">
                    </div>
                    <div class="date-hint">Book up to <?php echo $days_ahead; ?> days ahead. Tap <b>Pick date</b> for later dates.</div>
                </div>

                <div class="resv-step">
                    <h4><span class="n">2</span> Pick a time</h4>
                    <?php foreach ($slot_groups as $label => $g): ?>
                        <div class="slot-group">
                            <div class="lbl"><i class="fa-solid <?php echo $g[0]; ?>"></i> <?php echo $label; ?></div>
                            <div class="time-grid">
                                <?php foreach ($g[1] as $t): ?>
                                    <label class="choice">
                                        <input type="radio" name="reservation_time" value="<?php echo $t; ?>" <?php echo $t === $sel_time ? 'checked' : ''; ?> required>
                                        <span class="time-chip"><?php echo date('g:i A', strtotime($t)); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="resv-step">
                    <h4><span class="n">3</span> How many guests?</h4>
                    <div style="display:flex; align-items:center; flex-wrap:wrap; gap:8px;">
                        <div class="guest-stepper">
                            <button type="button" id="gMinus" aria-label="Fewer guests"><i class="fa-solid fa-minus"></i></button>
                            <input type="number" name="guests" id="guests" value="<?php echo $sel_guests; ?>" min="1" max="20" required>
                            <button type="button" id="gPlus" aria-label="More guests"><i class="fa-solid fa-plus"></i></button>
                        </div>
                        <span class="guest-note">Tables that fit your group are shown below.</span>
                    </div>
                </div>

                <div class="resv-step" style="margin-bottom:0;">
                    <h4><span class="n">4</span> Select your table</h4>
                    <div class="table-grid">
                        <?php foreach ($tables as $t): ?>
                            <label class="choice" data-cap="<?php echo (int)$t['capacity']; ?>">
                                <input type="radio" name="table_id" value="<?php echo (int)$t['table_id']; ?>" data-num="<?php echo (int)$t['table_number']; ?>" <?php echo (int)$t['table_id'] === $sel_table ? 'checked' : ''; ?> required>
                                <span class="table-opt">
                                    <i class="fa-solid fa-chair t-ic"></i>
                                    <strong>Table <?php echo (int)$t['table_number']; ?></strong>
                                    <small>Seats <?php echo (int)$t['capacity']; ?></small>
                                    <span class="seats"><?php echo str_repeat('<i></i>', min(10, (int)$t['capacity'])); ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="no-table" id="noTable"><i class="fa-solid fa-triangle-exclamation"></i> No single table fits this many guests. Please call us for large groups.</div>
                </div>
            </div>

            <aside class="glass-card resv-summary">
                <h3><i class="fa-solid fa-clipboard-check" style="color:var(--primary);"></i> Your Booking</h3>
                <div class="sum-line"><span>Date</span><strong id="sDate">—</strong></div>
                <div class="sum-line"><span>Time</span><strong id="sTime">Choose a slot</strong></div>
                <div class="sum-line"><span>Guests</span><strong id="sGuests">—</strong></div>
                <div class="sum-line"><span>Table</span><strong id="sTable">Choose a table</strong></div>
                <button type="submit" class="btn pill-btn"><i class="fa-solid fa-calendar-check"></i> Confirm Reservation</button>
                <div class="info-list">
                    <div><i class="fa-solid fa-clock"></i><span>Lunch 12–3 PM · Dinner 7–11 PM</span></div>
                    <div><i class="fa-solid fa-hourglass-half"></i><span>We hold your table for 15 minutes.</span></div>
                    <div><i class="fa-solid fa-phone"></i><span>Group of 10+? Call +91 98765 43210</span></div>
                </div>
            </aside>
        </form>

        <?php if (!empty($upcoming)): ?>
            <div class="glass-card upcoming">
                <h3><i class="fa-solid fa-calendar-days" style="color:var(--primary);"></i> Your upcoming reservations</h3>
                <?php foreach ($upcoming as $r): ?>
                    <div class="resv-item">
                        <div class="cal-badge"><b><?php echo date('d', strtotime($r['reservation_date'])); ?></b><small><?php echo date('M', strtotime($r['reservation_date'])); ?></small></div>
                        <div class="what">
                            <strong><?php echo date('l', strtotime($r['reservation_date'])); ?>, <?php echo date('h:i A', strtotime($r['reservation_time'])); ?></strong>
                            <span>Table #<?php echo (int)$r['table_number']; ?> · <?php echo (int)$r['guests']; ?> guest<?php echo $r['guests'] == 1 ? '' : 's'; ?></span>
                        </div>
                        <span class="status-badge sb-<?php echo $r['status'] === 'confirmed' ? 'delivered' : 'pending'; ?>"><span class="dot"></span><?php echo ucfirst($r['status']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var form = document.getElementById('resvForm');
    var guests = document.getElementById('guests');
    function checked(name) { return form.querySelector('input[name="' + name + '"]:checked'); }

    // Disable time slots that have already passed today
    function refreshSlots() {
        var d = checked('reservation_date'), now = new Date();
        var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        form.querySelectorAll('input[name="reservation_time"]').forEach(function (r) {
            var p = r.value.split(':'), past = false;
            if (d && d.value === todayStr) past = (+p[0] * 60 + +p[1]) <= (now.getHours() * 60 + now.getMinutes());
            r.disabled = past;
            if (past && r.checked) r.checked = false;
        });
    }

    // Only show tables big enough for the group
    function refreshTables() {
        var g = Math.max(1, Math.min(20, parseInt(guests.value, 10) || 1)), any = false;
        form.querySelectorAll('.table-grid .choice').forEach(function (c) {
            var fits = +c.dataset.cap >= g;
            c.classList.toggle('too-small', !fits);
            var r = c.querySelector('input');
            r.disabled = !fits;
            if (!fits && r.checked) r.checked = false;
            if (fits) any = true;
        });
        document.getElementById('noTable').style.display = any ? 'none' : 'block';
    }

    function refreshSummary() {
        var d = checked('reservation_date'), t = checked('reservation_time'), tb = checked('table_id');
        document.getElementById('sDate').textContent = d ? new Date(d.value + 'T00:00').toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' }) : '—';
        document.getElementById('sTime').textContent = t ? t.nextElementSibling.textContent : 'Choose a slot';
        var g = parseInt(guests.value, 10) || 1;
        document.getElementById('sGuests').textContent = g + (g === 1 ? ' guest' : ' guests');
        document.getElementById('sTable').textContent = tb ? 'Table ' + tb.dataset.num : 'Choose a table';
    }

    // Custom date: open the calendar, then show the picked date in the chip
    var cRadio = document.getElementById('customDateRadio'), cInput = document.getElementById('customDateInput'), cChip = document.getElementById('customDateChip');
    function openPicker(e) {
        if (e) e.preventDefault();
        if (typeof cInput.showPicker === 'function') { try { cInput.showPicker(); return; } catch (err) {} }
        cInput.focus(); cInput.click();
    }
    cChip.addEventListener('click', openPicker);
    document.getElementById('pickDateBtn').addEventListener('click', openPicker);
    cInput.addEventListener('change', function () {
        var v = cInput.value;
        if (!v || v < cInput.min || v > cInput.max) return;
        var same = form.querySelector('input[name="reservation_date"][value="' + v + '"]:not(#customDateRadio)');
        if (same) { same.checked = true; cRadio.value = ''; resetChip(); }
        else {
            var d = new Date(v + 'T00:00');
            cRadio.value = v; cRadio.checked = true;
            cChip.innerHTML = '<span class="d">' + d.toLocaleDateString('en-IN', { weekday: 'short' }) + '</span><span class="n">' + String(d.getDate()).padStart(2, '0') + '</span><span class="m">' + d.toLocaleDateString('en-IN', { month: 'short' }) + '</span>';
        }
        refreshAll();
    });
    function resetChip() { cChip.innerHTML = '<span class="d">More</span><span class="n"><i class="fa-regular fa-calendar-plus"></i></span><span class="m">Pick date</span>'; }

    function refreshAll() { refreshSlots(); refreshTables(); refreshSummary(); }

    // If today's slots are all over, start on the next day instead
    function firstDayWithSlots() {
        var d = checked('reservation_date');
        if (!d || d !== form.querySelector('input[name="reservation_date"]')) return;
        refreshSlots();
        var open = form.querySelectorAll('input[name="reservation_time"]:not(:disabled)').length;
        if (!open) { var next = form.querySelectorAll('input[name="reservation_date"]')[1]; if (next) next.checked = true; }
    }
    firstDayWithSlots();
    document.getElementById('gMinus').addEventListener('click', function () { guests.value = Math.max(1, (parseInt(guests.value, 10) || 1) - 1); refreshAll(); });
    document.getElementById('gPlus').addEventListener('click', function () { guests.value = Math.min(20, (parseInt(guests.value, 10) || 1) + 1); refreshAll(); });
    form.addEventListener('change', refreshAll);
    guests.addEventListener('input', refreshAll);
    refreshAll();
})();
</script>

<?php include 'includes/footer.php'; ?>
