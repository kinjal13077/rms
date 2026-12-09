<?php
require_once __DIR__ . '/admin_init.php';

function find_category($conn, $id) {
    $stmt = $conn->prepare("SELECT c.*, (SELECT COUNT(*) FROM menu_items mi WHERE mi.category_id = c.category_id) AS item_count
                            FROM categories c WHERE c.category_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

$errors = [];
$form = null;
$open_modal = false;

// ---------- Add / rename ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_category'])) {
    $id = (int) ($_POST['category_id'] ?? 0);
    $name = trim(preg_replace('/\s+/', ' ', $_POST['category_name'] ?? ''));
    $form = ['category_id' => $id, 'category_name' => $name];

    if (!admin_csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif ($id > 0 && !find_category($conn, $id)) {
        admin_flash('error', 'That category no longer exists.');
        admin_redirect('categories.php');
    } elseif ($name === '') {
        $errors[] = 'Category name is required.';
    } elseif (mb_strlen($name) > 100) {
        $errors[] = 'Category name must be 100 characters or fewer.';
    } else {
        $stmt = $conn->prepare("SELECT category_id FROM categories WHERE LOWER(category_name) = LOWER(?) AND category_id <> ?");
        $stmt->bind_param("si", $name, $id);
        $stmt->execute();
        if ($stmt->get_result()->fetch_row()) {
            $errors[] = 'A category named "' . $name . '" already exists.';
        }
        $stmt->close();
    }

    if (!$errors) {
        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE categories SET category_name=? WHERE category_id=?");
            $stmt->bind_param("si", $name, $id);
            $stmt->execute();
            $stmt->close();
            admin_flash('success', 'Category renamed to "' . $name . '".');
        } else {
            $stmt = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
            $stmt->bind_param("s", $name);
            $stmt->execute();
            $stmt->close();
            admin_flash('success', 'Category "' . $name . '" was added.');
        }
        admin_redirect('categories.php');
    }
    $open_modal = true;
}

// ---------- Delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_category'])) {
    if (!admin_csrf_valid()) {
        admin_flash('error', 'Your session expired. Please try again.');
        admin_redirect('categories.php');
    }
    $cat = find_category($conn, (int) $_POST['delete_category']);
    if (!$cat) {
        admin_flash('error', 'That category was already deleted.');
    } elseif ((int) $cat['item_count'] > 0) {
        // Deleting would cascade to its menu items and to past order details.
        admin_flash('error', '"' . $cat['category_name'] . '" still has ' . $cat['item_count'] . ' menu item(s). Move them to another category or delete them first.');
    } else {
        $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
        $stmt->bind_param("i", $cat['category_id']);
        $stmt->execute();
        $stmt->close();
        admin_flash('success', 'Category "' . $cat['category_name'] . '" was deleted.');
    }
    admin_redirect('categories.php');
}

// ---------- Edit link (also works without JavaScript) ----------
if (!$open_modal && isset($_GET['edit'])) {
    $form = find_category($conn, (int) $_GET['edit']);
    if (!$form) {
        admin_flash('error', 'That category no longer exists.');
        admin_redirect('categories.php');
    }
    $open_modal = true;
}

$page_title = "Categories";
include 'admin_header.php';

$total_rows = (int) $conn->query("SELECT COUNT(*) AS c FROM categories")->fetch_assoc()['c'];
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$categories = $conn->query("SELECT c.*, COUNT(mi.item_id) AS item_count
                             FROM categories c LEFT JOIN menu_items mi ON mi.category_id = c.category_id
                             GROUP BY c.category_id ORDER BY c.category_name
                             LIMIT $perPage OFFSET $offset");

$is_edit = $form && (int) $form['category_id'] > 0;
$close_url = admin_url_without('categories.php');
$edit_sep = strpos($close_url, '?') !== false ? '&' : '?';
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-tags"></i> Manage Categories</h2>

<button type="button" class="btn" style="margin-bottom:20px;" id="addCategoryBtn"><i class="fa-solid fa-plus"></i> Add New Category</button>

<div class="modal-overlay<?php echo $open_modal ? ' show' : ''; ?>" id="categoryModal" data-close-url="<?php echo htmlspecialchars($close_url); ?>" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
    <div class="modal-box" style="max-width:480px;">
        <button type="button" class="modal-close" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        <div class="form-wrapper">
            <h3 style="margin-bottom:14px;" id="categoryModalTitle"><?php echo $is_edit ? 'Rename Category' : 'Add New Category'; ?></h3>

            <div class="modal-errors" id="categoryErrors">
                <?php foreach ($errors as $e): ?>
                    <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($e); ?></div>
                <?php endforeach; ?>
            </div>

            <form method="POST" id="categoryForm" class="admin-modal-form" novalidate>
                <?php echo admin_csrf_field(); ?>
                <input type="hidden" name="save_category" value="1">
                <input type="hidden" name="category_id" value="<?php echo (int) ($form['category_id'] ?? 0); ?>">
                <div class="form-group">
                    <label for="f_category_name">Category Name</label>
                    <input type="text" id="f_category_name" name="category_name" maxlength="100" required value="<?php echo htmlspecialchars($form['category_name'] ?? ''); ?>">
                </div>
                <div class="modal-actions">
                    <button type="submit" class="btn" data-submit><i class="fa-solid fa-floppy-disk"></i> <span data-submit-text><?php echo $is_edit ? 'Save Changes' : 'Add Category'; ?></span></button>
                    <a href="<?php echo htmlspecialchars($close_url); ?>" class="btn btn-cancel" data-modal-close>Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="search-box" style="margin:0 0 20px;">
    <input type="text" id="categorySearch" placeholder="Search categories...">
    <i class="fa-solid fa-magnifying-glass"></i>
</div>

<div class="table-wrapper">
    <table id="categoryTable">
        <tr><th>ID</th><th>Category Name</th><th>Menu Items</th><th>Action</th></tr>
        <?php if ($total_rows === 0): ?>
        <tr><td colspan="4" style="text-align:center; color:var(--muted);">No categories yet.</td></tr>
        <?php endif; ?>
        <?php while ($c = $categories->fetch_assoc()):
            $count = (int) $c['item_count'];
            $edit_data = ['category_id' => (int) $c['category_id'], 'category_name' => $c['category_name']];
        ?>
        <tr>
            <td><?php echo $c['category_id']; ?></td>
            <td><?php echo htmlspecialchars($c['category_name']); ?></td>
            <td><span class="status-pill status-confirmed"><?php echo $count; ?> item(s)</span></td>
            <td class="admin-actions">
                <a href="<?php echo htmlspecialchars($close_url . $edit_sep . 'edit=' . $c['category_id']); ?>" class="btn btn-sm js-edit-category" data-category="<?php echo htmlspecialchars(json_encode($edit_data), ENT_QUOTES); ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                <form method="POST" class="inline-form">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="delete_category" value="<?php echo $c['category_id']; ?>">
                    <?php if ($count > 0): ?>
                        <button type="submit" class="btn btn-sm btn-danger" title="Move or delete its <?php echo $count; ?> menu item(s) first"><i class="fa-solid fa-trash"></i> Delete</button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-sm btn-danger confirm-delete" data-confirm="Delete the category &quot;<?php echo htmlspecialchars($c['category_name']); ?>&quot;?"><i class="fa-solid fa-trash"></i> Delete</button>
                    <?php endif; ?>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('categoryModal');
    var form = document.getElementById('categoryForm');

    function fill(data) {
        var isEdit = !!(data && data.category_id);
        form.category_id.value = isEdit ? data.category_id : 0;
        form.category_name.value = isEdit ? data.category_name : '';
        document.getElementById('categoryModalTitle').textContent = isEdit ? 'Rename Category' : 'Add New Category';
        form.querySelector('[data-submit-text]').textContent = isEdit ? 'Save Changes' : 'Add Category';
        document.getElementById('categoryErrors').innerHTML = '';
    }

    document.getElementById('addCategoryBtn').addEventListener('click', function () {
        fill(null);
        AdminUI.openModal(modal);
    });

    document.querySelectorAll('.js-edit-category').forEach(function (link) {
        link.addEventListener('click', function (e) {
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
            e.preventDefault();
            fill(JSON.parse(link.dataset.category));
            AdminUI.openModal(modal);
        });
    });

    document.getElementById('categorySearch').addEventListener('input', function () {
        var term = this.value.trim().toLowerCase();
        document.querySelectorAll('#categoryTable tr:not(:first-child)').forEach(function (row) {
            if (row.children.length < 2) return;
            row.style.display = row.children[1].textContent.toLowerCase().includes(term) ? '' : 'none';
        });
    });
});
</script>

<?php include 'admin_footer.php'; ?>
