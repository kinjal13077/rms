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
                <div class="resv-step date-step">
                    <h4><span class="n">1</span> Choose a date <button type="button" class="pick-date-btn" id="pickDateBtn" aria-haspopup="dialog" aria-controls="tbCal"><i class="fa-regular fa-calendar"></i> Other date</button></h4>
                    <div class="date-strip">
                        <?php for ($i = 0; $i < 7; $i++):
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
                        <?php $custom_sel = $sel_date > date('Y-m-d', strtotime('+6 day')); ?>
                        <label class="choice custom-date">
                            <input type="radio" name="reservation_date" id="customDateRadio" value="<?php echo $custom_sel ? htmlspecialchars($sel_date) : ''; ?>" <?php echo $custom_sel ? 'checked' : ''; ?>>
                            <span class="date-chip" id="customDateChip">
                                <?php if ($custom_sel): $cts = strtotime($sel_date); ?>
                                    <span class="d"><?php echo date('D', $cts); ?></span><span class="n"><?php echo date('d', $cts); ?></span><span class="m"><?php echo date('M', $cts); ?></span>
                                <?php else: ?>
                                    <span class="d">More</span><span class="n"><i class="fa-regular fa-calendar-plus"></i></span><span class="m">dates</span>
                                <?php endif; ?>
                            </span>
                        </label>
                    </div>
                    <div class="date-hint"><i class="fa-solid fa-circle-info"></i> Bookings open up to <?php echo $days_ahead; ?> days ahead.</div>

                    <!-- Themed calendar -->
                    <div class="tb-cal-backdrop" id="calBackdrop" hidden></div>
                    <div class="tb-cal" id="tbCal" role="dialog" aria-modal="true" aria-labelledby="calTitle" hidden
                         data-min="<?php echo date('Y-m-d'); ?>" data-max="<?php echo date('Y-m-d', strtotime("+$days_ahead day")); ?>">
                        <div class="tb-cal-head">
                            <div class="tb-cal-brand">
                                <span class="tb-cal-logo"><i class="fa-solid fa-utensils"></i></span>
                                <div><strong>Tasty Bites</strong><small>Reserve your table</small></div>
                            </div>
                            <button type="button" class="tb-cal-x" id="calClose" aria-label="Close calendar"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div class="tb-cal-nav">
                            <button type="button" id="calPrev" aria-label="Previous month"><i class="fa-solid fa-chevron-left"></i></button>
                            <span id="calTitle">Month</span>
                            <button type="button" id="calNext" aria-label="Next month"><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                        <div class="tb-cal-week"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>
                        <div class="tb-cal-grid" id="calGrid" role="grid"></div>
                        <div class="tb-cal-foot">
                            <span><i class="dot-today"></i> Today</span>
                            <span><i class="dot-sel"></i> Selected</span>
                            <button type="button" id="calToday">Today</button>
                        </div>
                    </div>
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

    // ----- Themed calendar -----
    var cal = document.getElementById('tbCal'), backdrop = document.getElementById('calBackdrop');
    var grid = document.getElementById('calGrid'), title = document.getElementById('calTitle');
    var cRadio = document.getElementById('customDateRadio'), cChip = document.getElementById('customDateChip');
    var MIN = cal.dataset.min, MAX = cal.dataset.max, view;
    var MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    function ymd(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function parse(v) { var p = v.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function render() {
        var y = view.getFullYear(), m = view.getMonth();
        title.textContent = MONTHS[m] + ' ' + y;
        var minD = parse(MIN), maxD = parse(MAX);
        document.getElementById('calPrev').disabled = (y < minD.getFullYear() || (y === minD.getFullYear() && m <= minD.getMonth()));
        document.getElementById('calNext').disabled = (y > maxD.getFullYear() || (y === maxD.getFullYear() && m >= maxD.getMonth()));
        var sel = checked('reservation_date'), selV = sel ? sel.value : '';
        var start = new Date(y, m, 1).getDay(), days = new Date(y, m + 1, 0).getDate(), html = '';
        for (var i = 0; i < start; i++) html += '<span class="tb-day blank"></span>';
        for (var d = 1; d <= days; d++) {
            var v = ymd(new Date(y, m, d)), off = v < MIN || v > MAX;
            var cls = 'tb-day' + (v === MIN ? ' today' : '') + (v === selV ? ' sel' : '') + (off ? ' off' : '');
            html += '<button type="button" class="' + cls + '" data-v="' + v + '"' + (off ? ' disabled' : '') + ' aria-label="' + parse(v).toDateString() + '">' + d + '</button>';
        }
        grid.innerHTML = html;
    }
    function openCal(e) {
        if (e) e.preventDefault();
        var sel = checked('reservation_date');
        view = parse(sel && sel.value ? sel.value : MIN); view.setDate(1);
        render();
        // Phones: show as a bottom sheet at the top level of the page (above the chat widget)
        var home = document.querySelector('.date-step');
        if (window.innerWidth <= 600) { document.body.appendChild(backdrop); document.body.appendChild(cal); }
        else if (cal.parentNode !== home) { home.appendChild(backdrop); home.appendChild(cal); }
        cal.hidden = false; backdrop.hidden = false;
        requestAnimationFrame(function () { cal.classList.add('open'); backdrop.classList.add('open'); });
        var focus = grid.querySelector('.sel:not(:disabled)') || grid.querySelector('.tb-day:not(.off):not(.blank)');
        if (focus) focus.focus({ preventScroll: true });
    }
    function closeCal() {
        cal.classList.remove('open'); backdrop.classList.remove('open');
        setTimeout(function () { cal.hidden = true; backdrop.hidden = true; }, 180);
    }
    function pick(v) {
        var same = form.querySelector('input[name="reservation_date"][value="' + v + '"]:not(#customDateRadio)');
        if (same) { same.checked = true; cRadio.value = ''; resetChip(); }
        else {
            var d = parse(v);
            cRadio.value = v; cRadio.checked = true;
            cChip.innerHTML = '<span class="d">' + d.toLocaleDateString('en-IN', { weekday: 'short' }) + '</span><span class="n">' + String(d.getDate()).padStart(2, '0') + '</span><span class="m">' + d.toLocaleDateString('en-IN', { month: 'short' }) + '</span>';
        }
        refreshAll(); closeCal();
    }
    function resetChip() { cChip.innerHTML = '<span class="d">More</span><span class="n"><i class="fa-regular fa-calendar-plus"></i></span><span class="m">dates</span>'; }

    document.getElementById('pickDateBtn').addEventListener('click', openCal);
    cChip.addEventListener('click', openCal);
    document.getElementById('calClose').addEventListener('click', closeCal);
    backdrop.addEventListener('click', closeCal);
    document.getElementById('calPrev').addEventListener('click', function () { view.setMonth(view.getMonth() - 1); render(); });
    document.getElementById('calNext').addEventListener('click', function () { view.setMonth(view.getMonth() + 1); render(); });
    document.getElementById('calToday').addEventListener('click', function () { pick(MIN); });
    grid.addEventListener('click', function (e) { var b = e.target.closest('.tb-day'); if (b && !b.disabled && b.dataset.v) pick(b.dataset.v); });
    grid.addEventListener('keydown', function (e) {
        var b = e.target.closest('.tb-day'); if (!b || !b.dataset.v) return;
        var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
        if (!step) return;
        e.preventDefault();
        var d = parse(b.dataset.v); d.setDate(d.getDate() + step); var v = ymd(d);
        if (v < MIN || v > MAX) return;
        if (d.getMonth() !== view.getMonth()) { view = new Date(d.getFullYear(), d.getMonth(), 1); render(); }
        var t = grid.querySelector('[data-v="' + v + '"]'); if (t) t.focus();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !cal.hidden) closeCal(); });
    document.addEventListener('click', function (e) {
        if (cal.hidden || window.innerWidth <= 600) return;
        if (!cal.contains(e.target) && !e.target.closest('#pickDateBtn') && !e.target.closest('#customDateChip')) closeCal();
    });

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
