<?php
$page_title = "Categories";
include 'admin_header.php';

$errors = [];
$success = '';

if (isset($_POST['add_category'])) {
    $name = trim($_POST['category_name']);
    if (!empty($name)) {
        $stmt = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $success = "Category added successfully.";
        $stmt->close();
    } else {
        $errors[] = "Category name is required.";
    }
}

if (isset($_POST['rename_category'])) {
    $id = (int) $_POST['category_id'];
    $name = trim($_POST['category_name']);
    if (!empty($name)) {
        $stmt = $conn->prepare("UPDATE categories SET category_name=? WHERE category_id=?");
        $stmt->bind_param("si", $name, $id);
        $stmt->execute();
        $stmt->close();
        header("Location: categories.php");
        exit();
    }
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: categories.php");
    exit();
}

$edit_category = null;
if (isset($_GET['edit'])) {
    $id = (int) $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_category = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$total_rows = $conn->query("SELECT COUNT(*) AS c FROM categories")->fetch_assoc()['c'];
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$categories = $conn->query("SELECT c.*, COUNT(mi.item_id) AS item_count
                             FROM categories c LEFT JOIN menu_items mi ON mi.category_id = c.category_id
                             GROUP BY c.category_id ORDER BY c.category_name
                             LIMIT $perPage OFFSET $offset");
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-tags"></i> Manage Categories</h2>

<?php foreach ($errors as $e): ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $e; ?></div><?php endforeach; ?>
<?php if ($success): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $success; ?></div><?php endif; ?>

<button type="button" class="btn" style="margin-bottom:20px;" onclick="openCategoryModal()"><i class="fa-solid fa-plus"></i> Add New Category</button>

<div class="modal-overlay" id="categoryModal" <?php echo $edit_category ? 'style="display:flex;"' : ''; ?>>
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeCategoryModal()"><i class="fa-solid fa-xmark"></i></button>
        <div class="form-wrapper">
            <h3 style="margin-bottom:14px;"><?php echo $edit_category ? 'Rename Category' : 'Add New Category'; ?></h3>
            <form method="POST">
                <?php if ($edit_category): ?>
                    <input type="hidden" name="category_id" value="<?php echo $edit_category['category_id']; ?>">
                <?php endif; ?>
                <div class="form-group">
                    <label>Category Name</label>
                    <input type="text" name="category_name" required value="<?php echo htmlspecialchars($edit_category['category_name'] ?? ''); ?>">
                </div>
                <button type="submit" name="<?php echo $edit_category ? 'rename_category' : 'add_category'; ?>" class="btn"><i class="fa-solid fa-floppy-disk"></i> <?php echo $edit_category ? 'Save Changes' : 'Add Category'; ?></button>
                <a href="categories.php" class="btn btn-sm" style="background:#999;" onclick="closeCategoryModal()">Cancel</a>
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
        <?php while ($c = $categories->fetch_assoc()): ?>
        <tr>
            <td><?php echo $c['category_id']; ?></td>
            <td><?php echo htmlspecialchars($c['category_name']); ?></td>
            <td><span class="status-pill status-confirmed"><?php echo $c['item_count']; ?> item(s)</span></td>
            <td>
                <a href="categories.php?edit=<?php echo $c['category_id']; ?>" class="btn btn-sm"><i class="fa-solid fa-pen"></i> Edit</a>
                <a href="categories.php?delete=<?php echo $c['category_id']; ?>" class="btn btn-sm btn-danger confirm-delete"><i class="fa-solid fa-trash"></i> Delete</a>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
function openCategoryModal() {
    document.getElementById('categoryModal').classList.add('show');
}
function closeCategoryModal() {
    document.getElementById('categoryModal').classList.remove('show');
}
document.getElementById('categoryModal').addEventListener('click', function (e) {
    if (e.target === this) closeCategoryModal();
});

document.getElementById('categorySearch').addEventListener('input', function () {
    const term = this.value.trim().toLowerCase();
    document.querySelectorAll('#categoryTable tr:not(:first-child)').forEach(function (row) {
        const name = row.children[1].textContent.toLowerCase();
        row.style.display = name.includes(term) ? '' : 'none';
    });
});
</script>

<?php include 'admin_footer.php'; ?>
