<?php
$page_title = "Users";
include 'admin_header.php';

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role='customer'");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: users.php");
    exit();
}

$total_rows = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='customer'")->fetch_assoc()['c'];
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$users = $conn->query("SELECT u.*, COUNT(o.order_id) AS order_count, COALESCE(SUM(CASE WHEN o.payment_status='paid' THEN o.total_amount ELSE 0 END),0) AS total_spent
                        FROM users u LEFT JOIN orders o ON o.user_id = u.user_id
                        WHERE u.role='customer' GROUP BY u.user_id ORDER BY u.created_at DESC
                        LIMIT $perPage OFFSET $offset");
$user_count = $total_rows;
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-users"></i> Manage Customers</h2>

<div class="search-box" style="margin:0 0 20px;">
    <input type="text" id="userSearch" placeholder="Search by name or email...">
    <i class="fa-solid fa-magnifying-glass"></i>
</div>

<div class="category-filter" id="userFilter" style="justify-content:flex-start;">
    <a href="#" data-filter="all" class="active">All</a>
    <a href="#" data-filter="ordered">Has Ordered</a>
    <a href="#" data-filter="none">No Orders Yet</a>
</div>

<p style="color:var(--muted); margin-bottom:16px;"><?php echo $user_count; ?> customer(s) registered</p>

<div class="table-wrapper">
    <table id="userTable">
        <tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Orders</th><th>Total Spent</th><th>Joined</th><th>Action</th></tr>
        <?php while ($u = $users->fetch_assoc()): ?>
        <tr>
            <td><?php echo $u['user_id']; ?></td>
            <td><?php echo htmlspecialchars($u['full_name']); ?></td>
            <td><?php echo htmlspecialchars($u['email']); ?></td>
            <td><?php echo htmlspecialchars($u['phone']); ?></td>
            <td><span class="status-pill status-confirmed"><?php echo $u['order_count']; ?></span></td>
            <td>₹<?php echo number_format($u['total_spent'], 2); ?></td>
            <td><?php echo date('d M Y', strtotime($u['created_at'])); ?></td>
            <td><a href="users.php?delete=<?php echo $u['user_id']; ?>" class="btn btn-sm btn-danger confirm-delete"><i class="fa-solid fa-trash"></i> Delete</a></td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
let activeUserFilter = 'all';

function applyUserFilters() {
    const term = document.getElementById('userSearch').value.trim().toLowerCase();
    document.querySelectorAll('#userTable tr:not(:first-child)').forEach(function (row) {
        const name = row.children[1].textContent.toLowerCase();
        const email = row.children[2].textContent.toLowerCase();
        const orders = parseInt(row.children[4].textContent.trim(), 10) || 0;
        const matchesSearch = name.includes(term) || email.includes(term);
        const matchesFilter = activeUserFilter === 'all' ||
            (activeUserFilter === 'ordered' && orders > 0) ||
            (activeUserFilter === 'none' && orders === 0);
        row.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
    });
}

document.getElementById('userSearch').addEventListener('input', applyUserFilters);

document.querySelectorAll('#userFilter a').forEach(function (link) {
    link.addEventListener('click', function (e) {
        e.preventDefault();
        document.querySelectorAll('#userFilter a').forEach(a => a.classList.remove('active'));
        this.classList.add('active');
        activeUserFilter = this.dataset.filter;
        applyUserFilters();
    });
});
</script>

<?php include 'admin_footer.php'; ?>
