<?php
ob_start();
require_once __DIR__ . '/admin_init.php';

$valid_reservation_statuses = ['pending','confirmed','cancelled'];

if (isset($_POST['update_reservation'])) {
    $id = (int) $_POST['reservation_id'];
    $status = in_array($_POST['status'] ?? '', $valid_reservation_statuses, true) ? $_POST['status'] : null;

    $ok = false;
    if (admin_csrf_valid() && $id > 0 && $status) {
        $stmt = $conn->prepare("UPDATE reservations SET status=? WHERE reservation_id=?");
        $stmt->bind_param("si", $status, $id);
        $ok = $stmt->execute();
        $stmt->close();
    }

    if (isset($_POST['ajax'])) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $ok,
            'reservation_id' => $id,
            'status' => $status,
        ]);
        exit();
    }

    ob_end_clean();
    admin_flash($ok ? 'success' : 'error', $ok ? 'Status updated.' : 'The status could not be updated. Please try again.');
    $redirect = isset($_GET['status']) ? "reservations.php?status=" . urlencode($_GET['status']) : "reservations.php";
    $redirect .= (strpos($redirect, '?') !== false ? '&' : '?') . "updated=" . $id;
    header("Location: " . $redirect);
    exit();
}
ob_end_flush();

$page_title = "Reservations";
include 'admin_header.php';

$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$where = $status_filter !== '' ? " WHERE r.status = ?" : "";

if ($status_filter !== '') {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM reservations r" . $where);
    $stmt->bind_param("s", $status_filter);
    $stmt->execute();
    $total_rows = (int) $stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
} else {
    $total_rows = (int) $conn->query("SELECT COUNT(*) AS c FROM reservations")->fetch_assoc()['c'];
}
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$sql = "SELECT r.*, u.full_name, u.phone, t.table_number FROM reservations r
        JOIN users u ON r.user_id = u.user_id
        JOIN restaurant_tables t ON r.table_id = t.table_id" . $where . "
        ORDER BY r.reservation_date DESC, r.reservation_time DESC LIMIT ? OFFSET ?";
if ($status_filter !== '') {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sii", $status_filter, $perPage, $offset);
} else {
    $stmt = $conn->prepare("SELECT r.*, u.full_name, u.phone, t.table_number FROM reservations r
        JOIN users u ON r.user_id = u.user_id
        JOIN restaurant_tables t ON r.table_id = t.table_id
        ORDER BY r.reservation_date DESC, r.reservation_time DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $perPage, $offset);
}
$stmt->execute();
$reservations = $stmt->get_result();
$res_count = $total_rows;
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-calendar-check"></i> Manage Reservations</h2>

<div class="category-filter" style="justify-content:flex-start;">
    <a href="reservations.php" class="<?php echo $status_filter === '' ? 'active' : ''; ?>">All</a>
    <?php foreach (['pending','confirmed','cancelled'] as $s): ?>
        <a href="reservations.php?status=<?php echo $s; ?>" class="<?php echo $status_filter === $s ? 'active' : ''; ?>"><?php echo ucfirst($s); ?></a>
    <?php endforeach; ?>
</div>

<div class="search-box" style="margin:0 0 20px;">
    <input type="text" id="reservationSearch" placeholder="Search by customer or phone...">
    <i class="fa-solid fa-magnifying-glass"></i>
</div>

<p style="color:var(--muted); margin-bottom:16px;"><?php echo $res_count; ?> reservation(s) found</p>

<div class="table-wrapper">
    <table id="reservationTable">
        <tr><th>ID</th><th>Customer</th><th>Phone</th><th>Table</th><th>Date</th><th>Time</th><th>Guests</th><th>Status</th><th>Update Status</th></tr>
        <?php if ($res_count === 0): ?>
        <tr><td colspan="9" style="text-align:center; color:var(--muted);">No reservations found.</td></tr>
        <?php endif; ?>
        <?php while ($r = $reservations->fetch_assoc()): ?>
        <tr id="reservation-row-<?php echo $r['reservation_id']; ?>">
            <td>#<?php echo $r['reservation_id']; ?></td>
            <td><?php echo htmlspecialchars($r['full_name']); ?></td>
            <td><?php echo htmlspecialchars($r['phone']); ?></td>
            <td>#<?php echo $r['table_number']; ?></td>
            <td><?php echo date('d M Y', strtotime($r['reservation_date'])); ?></td>
            <td><?php echo date('h:i A', strtotime($r['reservation_time'])); ?></td>
            <td><?php echo $r['guests']; ?></td>
            <td><span class="status-pill status-<?php echo $r['status']; ?>" data-status-pill><?php echo ucfirst($r['status']); ?></span></td>
            <td>
                <form method="POST" class="status-update-form" data-reservation-id="<?php echo $r['reservation_id']; ?>">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="reservation_id" value="<?php echo $r['reservation_id']; ?>">
                    <input type="hidden" name="status" value="<?php echo $r['status']; ?>" data-field-input="status">
                    <div class="status-btn-group" data-field="status">
                        <?php foreach (['pending','confirmed','cancelled'] as $s): ?>
                            <button type="button" class="status-btn status-btn-<?php echo $s; ?> <?php echo $r['status']===$s?'active':''; ?>" data-value="<?php echo $s; ?>"><?php echo ucfirst($s); ?></button>
                        <?php endforeach; ?>
                    </div>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
document.getElementById('reservationSearch').addEventListener('input', function () {
    const term = this.value.trim().toLowerCase();
    document.querySelectorAll('#reservationTable tr:not(:first-child)').forEach(function (row) {
        if (row.children.length < 3) return;
        const customer = row.children[1].textContent.toLowerCase();
        const phone = row.children[2].textContent.toLowerCase();
        row.style.display = (customer.includes(term) || phone.includes(term)) ? '' : 'none';
    });
});

// Status buttons: click to select + auto-save via AJAX, no page reload
document.querySelectorAll('.status-update-form').forEach(function (form) {
    const row = form.closest('tr');

    function submitUpdate(clickedBtn) {
        clickedBtn.classList.add('is-saving');
        form.querySelectorAll('.status-btn').forEach(b => b.disabled = true);

        const data = new FormData(form);
        data.append('ajax', '1');
        data.append('update_reservation', '1');

        fetch(window.location.pathname + window.location.search, {
            method: 'POST',
            body: data,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (res) {
            return res.text().then(function (text) {
                let json;
                try { json = JSON.parse(text); }
                catch (err) { throw new Error('Server did not return valid JSON: ' + text.slice(0, 300)); }
                return json;
            });
        })
        .then(function (json) {
            if (!json.success) throw new Error('Update rejected by server');

            clickedBtn.classList.remove('is-saving');
            form.querySelectorAll('.status-btn').forEach(b => b.disabled = false);
            clickedBtn.classList.add('just-saved');
            setTimeout(() => clickedBtn.classList.remove('just-saved'), 900);

            const pill = row.querySelector('[data-status-pill]');
            if (pill) {
                pill.classList.remove(...[...pill.classList].filter(c => c.startsWith('status-')));
                pill.classList.add('status-' + json.status);
                pill.textContent = json.status.charAt(0).toUpperCase() + json.status.slice(1);
                pill.classList.remove('pill-pulse');
                void pill.offsetWidth;
                pill.classList.add('pill-pulse');
            }

            row.classList.remove('row-updated');
            void row.offsetWidth;
            row.classList.add('row-updated');
        })
        .catch(function (err) {
            clickedBtn.classList.remove('is-saving');
            form.querySelectorAll('.status-btn').forEach(b => b.disabled = false);
            console.error(err);
            alert('Could not update status: ' + err.message);
        });
    }

    form.querySelectorAll('.status-btn-group').forEach(function (group) {
        const field = group.dataset.field;
        const input = form.querySelector('[data-field-input="' + field + '"]');

        group.querySelectorAll('.status-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (btn.classList.contains('active')) return;
                group.querySelectorAll('.status-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                input.value = btn.dataset.value;
                submitUpdate(btn);
            });
        });
    });
});
</script>

<?php include 'admin_footer.php'; ?>
