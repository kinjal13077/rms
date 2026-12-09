<?php
ob_start();
require_once __DIR__ . '/admin_init.php';

$valid_order_statuses = ['pending','preparing','ready','delivered','cancelled'];
$valid_payment_statuses = ['unpaid','paid'];

if (isset($_POST['update_status'])) {
    $order_id = (int) $_POST['order_id'];
    $order_status = in_array($_POST['order_status'] ?? '', $valid_order_statuses, true) ? $_POST['order_status'] : null;
    $payment_status = in_array($_POST['payment_status'] ?? '', $valid_payment_statuses, true) ? $_POST['payment_status'] : null;

    $ok = false;
    if (admin_csrf_valid() && $order_id > 0 && $order_status && $payment_status) {
        $stmt = $conn->prepare("UPDATE orders SET order_status=?, payment_status=? WHERE order_id=?");
        $stmt->bind_param("ssi", $order_status, $payment_status, $order_id);
        $ok = $stmt->execute();
        $stmt->close();
    }

    if (isset($_POST['ajax'])) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $ok,
            'order_id' => $order_id,
            'order_status' => $order_status,
            'payment_status' => $payment_status,
        ]);
        exit();
    }

    ob_end_clean();
    admin_flash($ok ? 'success' : 'error', $ok ? 'Status updated.' : 'The status could not be updated. Please try again.');
    $redirect = isset($_GET['status']) ? "orders.php?status=" . urlencode($_GET['status']) : "orders.php";
    $redirect .= (strpos($redirect, '?') !== false ? '&' : '?') . "updated=" . $order_id;
    header("Location: " . $redirect);
    exit();
}
ob_end_flush();

$page_title = "Orders";
include 'admin_header.php';

$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$where = $status_filter !== '' ? " WHERE o.order_status = ?" : "";

if ($status_filter !== '') {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM orders o" . $where);
    $stmt->bind_param("s", $status_filter);
    $stmt->execute();
    $total_rows = (int) $stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
} else {
    $total_rows = (int) $conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
}
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$sql = "SELECT o.*, u.full_name, u.phone FROM orders o JOIN users u ON o.user_id = u.user_id" . $where . " ORDER BY o.order_date DESC LIMIT ? OFFSET ?";
if ($status_filter !== '') {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sii", $status_filter, $perPage, $offset);
} else {
    $stmt = $conn->prepare("SELECT o.*, u.full_name, u.phone FROM orders o JOIN users u ON o.user_id = u.user_id ORDER BY o.order_date DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $perPage, $offset);
}
$stmt->execute();
$orders = $stmt->get_result();
$order_count = $total_rows;
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-receipt"></i> Manage Orders</h2>

<div class="category-filter" style="justify-content:flex-start;">
    <a href="orders.php" class="<?php echo $status_filter === '' ? 'active' : ''; ?>">All</a>
    <?php foreach (['pending','preparing','ready','delivered','cancelled'] as $s): ?>
        <a href="orders.php?status=<?php echo $s; ?>" class="<?php echo $status_filter === $s ? 'active' : ''; ?>"><?php echo ucfirst($s); ?></a>
    <?php endforeach; ?>
</div>

<div class="search-box" style="margin:0 0 20px;">
    <input type="text" id="orderSearch" placeholder="Search by customer or phone...">
    <i class="fa-solid fa-magnifying-glass"></i>
</div>

<p style="color:var(--muted); margin-bottom:16px;"><?php echo $order_count; ?> order(s) found</p>

<div class="table-wrapper">
    <table id="orderTable">
        <tr>
            <th>Order ID</th><th>Customer</th><th>Phone</th><th>Total</th>
            <th>Date</th><th>Update Status</th>
        </tr>
        <?php if ($order_count === 0): ?>
        <tr><td colspan="6" style="text-align:center; color:var(--muted);">No orders found.</td></tr>
        <?php endif; ?>
        <?php while ($o = $orders->fetch_assoc()): ?>
        <tr id="order-row-<?php echo $o['order_id']; ?>">
            <td>#<?php echo $o['order_id']; ?></td>
            <td><?php echo htmlspecialchars($o['full_name']); ?></td>
            <td><?php echo htmlspecialchars($o['phone']); ?></td>
            <td>₹<?php echo number_format($o['total_amount'], 2); ?></td>
            <td><?php echo date('d M Y, h:i A', strtotime($o['order_date'])); ?>
                <br><span class="status-pill status-<?php echo $o['payment_status']; ?>" data-payment-pill><?php echo ucfirst($o['payment_status']); ?></span>
            </td>
            <td>
                <form method="POST" class="status-update-form" data-order-id="<?php echo $o['order_id']; ?>">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="order_id" value="<?php echo $o['order_id']; ?>">
                    <input type="hidden" name="order_status" value="<?php echo $o['order_status']; ?>" data-field-input="order_status">
                    <input type="hidden" name="payment_status" value="<?php echo $o['payment_status']; ?>" data-field-input="payment_status">

                    <div class="status-btn-label">Order Status</div>
                    <div class="status-btn-group" data-field="order_status">
                        <?php foreach (['pending','preparing','ready','delivered','cancelled'] as $s): ?>
                            <button type="button" class="status-btn status-btn-<?php echo $s; ?> <?php echo $o['order_status']===$s?'active':''; ?>" data-value="<?php echo $s; ?>"><?php echo ucfirst($s); ?></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="status-btn-label">Payment</div>
                    <div class="status-btn-group" data-field="payment_status">
                        <?php foreach (['unpaid','paid'] as $p): ?>
                            <button type="button" class="status-btn status-btn-<?php echo $p; ?> <?php echo $o['payment_status']===$p?'active':''; ?>" data-value="<?php echo $p; ?>"><?php echo ucfirst($p); ?></button>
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
document.getElementById('orderSearch').addEventListener('input', function () {
    const term = this.value.trim().toLowerCase();
    document.querySelectorAll('#orderTable tr:not(:first-child)').forEach(function (row) {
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
        data.append('update_status', '1');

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

            const pill = row.querySelector('[data-payment-pill]');
            if (pill) {
                pill.classList.remove(...[...pill.classList].filter(c => c.startsWith('status-')));
                pill.classList.add('status-' + json.payment_status);
                pill.textContent = json.payment_status.charAt(0).toUpperCase() + json.payment_status.slice(1);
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
