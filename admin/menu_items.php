<?php
$page_title = "Menu Items";
include 'admin_header.php';

$errors = [];
$success = '';

// Add / Edit item
if (isset($_POST['save_item'])) {
    $item_id = (int) $_POST['item_id'];
    $category_id = (int) $_POST['category_id'];
    $item_name = trim($_POST['item_name']);
    $description = trim($_POST['description']);
    $price = (float) $_POST['price'];
    $availability = $_POST['availability'];
    $image = '';

    if (empty($item_name) || $price <= 0 || empty($category_id)) {
        $errors[] = "Please fill all required fields correctly.";
    } else {
        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed)) {
                $image = 'item_' . time() . '_' . rand(100, 999) . '.' . $ext;
                move_uploaded_file($_FILES['image']['tmp_name'], '../uploads/' . $image);
            }
        }

        if ($item_id > 0) {
            // Update: keep the existing image unless a new file was uploaded
            if ($image !== '') {
                $stmt = $conn->prepare("UPDATE menu_items SET category_id=?, item_name=?, description=?, price=?, availability=?, image=? WHERE item_id=?");
                $stmt->bind_param("issdssi", $category_id, $item_name, $description, $price, $availability, $image, $item_id);
            } else {
                $stmt = $conn->prepare("UPDATE menu_items SET category_id=?, item_name=?, description=?, price=?, availability=? WHERE item_id=?");
                $stmt->bind_param("issdsi", $category_id, $item_name, $description, $price, $availability, $item_id);
            }
            $stmt->execute();
            $success = "Menu item updated successfully.";
            $stmt->close();
        } else {
            // New item with no upload: fetch a real public food photo by name instead of a local placeholder
            if ($image === '') {
                $image = 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($item_name) . '.jpg';
            }
            $stmt = $conn->prepare("INSERT INTO menu_items (category_id, item_name, description, price, availability, image) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issdss", $category_id, $item_name, $description, $price, $availability, $image);
            $stmt->execute();
            $success = "Menu item added successfully.";
            $stmt->close();
        }
    }
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM menu_items WHERE item_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: menu_items.php");
    exit();
}

$edit_item = null;
if (isset($_GET['edit'])) {
    $id = (int) $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM menu_items WHERE item_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");

$total_rows = $conn->query("SELECT COUNT(*) AS c FROM menu_items")->fetch_assoc()['c'];
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$items = $conn->query("SELECT mi.*, c.category_name FROM menu_items mi JOIN categories c ON mi.category_id = c.category_id ORDER BY mi.item_id DESC LIMIT $perPage OFFSET $offset");
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-bowl-food"></i> Manage Menu Items</h2>

<?php foreach ($errors as $e): ?><div class="alert alert-error"><?php echo $e; ?></div><?php endforeach; ?>
<?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>

<button type="button" class="btn" style="margin-bottom:20px;" onclick="openItemModal()"><i class="fa-solid fa-plus"></i> Add New Item</button>

<div class="modal-overlay" id="itemModal" <?php echo $edit_item ? 'style="display:flex;"' : ''; ?>>
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeItemModal()"><i class="fa-solid fa-xmark"></i></button>
        <div class="form-wrapper">
            <h3 style="margin-bottom:14px;"><?php echo $edit_item ? 'Edit Item' : 'Add New Item'; ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="item_id" value="<?php echo $edit_item['item_id'] ?? 0; ?>">
                <div class="form-group">
                    <label>Category</label>
                    <select name="category_id" required>
                        <?php
                        $categories->data_seek(0);
                        while ($c = $categories->fetch_assoc()):
                            $sel = ($edit_item && $edit_item['category_id'] == $c['category_id']) ? 'selected' : '';
                        ?>
                        <option value="<?php echo $c['category_id']; ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($c['category_name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Item Name</label>
                    <input type="text" name="item_name" required value="<?php echo htmlspecialchars($edit_item['item_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="2"><?php echo htmlspecialchars($edit_item['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>Price (₹)</label>
                    <input type="number" step="0.01" name="price" required value="<?php echo $edit_item['price'] ?? ''; ?>">
                </div>
                <div class="form-group">
                    <label>Availability</label>
                    <select name="availability">
                        <option value="available" <?php echo (isset($edit_item['availability']) && $edit_item['availability'] === 'available') ? 'selected' : ''; ?>>Available</option>
                        <option value="unavailable" <?php echo (isset($edit_item['availability']) && $edit_item['availability'] === 'unavailable') ? 'selected' : ''; ?>>Unavailable</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Image</label>
                    <input type="file" name="image" accept="image/*">
                </div>
                <button type="submit" name="save_item" class="btn"><?php echo $edit_item ? 'Update Item' : 'Add Item'; ?></button>
                <a href="menu_items.php" class="btn btn-outline" style="background:#999;color:#fff;" onclick="closeItemModal()">Cancel</a>
            </form>
        </div>
    </div>
</div>

<div class="search-box" style="margin:0 0 20px;">
    <input type="text" id="itemSearch" placeholder="Search menu items...">
    <i class="fa-solid fa-magnifying-glass"></i>
</div>

<div class="category-filter" id="categoryFilter" style="justify-content:flex-start;">
    <a href="#" data-cat="all" class="active">All</a>
    <?php
    $categories->data_seek(0);
    while ($c = $categories->fetch_assoc()):
    ?>
    <a href="#" data-cat="<?php echo htmlspecialchars($c['category_name']); ?>"><?php echo htmlspecialchars($c['category_name']); ?></a>
    <?php endwhile; ?>
</div>

<div class="table-wrapper">
    <table id="itemTable">
        <tr><th>Image</th><th>Name</th><th>Category</th><th>Price</th><th>Status</th><th>Action</th></tr>
        <?php while ($item = $items->fetch_assoc()): ?>
        <tr>
            <td><img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(itemImageUrl($item['image'], '../uploads/')); ?>" style="width:50px;height:50px;object-fit:cover;border-radius:6px;" onerror="this.onerror=null;this.src='../assets/img/placeholder.svg'"></td>
            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
            <td><?php echo htmlspecialchars($item['category_name']); ?></td>
            <td>₹<?php echo number_format($item['price'], 2); ?></td>
            <td><span class="status-pill status-<?php echo $item['availability']; ?>"><?php echo ucfirst($item['availability']); ?></span></td>
            <td>
                <a href="menu_items.php?edit=<?php echo $item['item_id']; ?>" class="btn btn-sm"><i class="fa-solid fa-pen"></i> Edit</a>
                <a href="menu_items.php?delete=<?php echo $item['item_id']; ?>" class="btn btn-sm btn-danger confirm-delete"><i class="fa-solid fa-trash"></i> Delete</a>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
function openItemModal() {
    document.getElementById('itemModal').classList.add('show');
}
function closeItemModal() {
    document.getElementById('itemModal').classList.remove('show');
}
document.getElementById('itemModal').addEventListener('click', function (e) {
    if (e.target === this) closeItemModal();
});

let activeCategory = 'all';

function applyItemFilters() {
    const term = document.getElementById('itemSearch').value.trim().toLowerCase();
    document.querySelectorAll('#itemTable tr:not(:first-child)').forEach(function (row) {
        const name = row.children[1].textContent.toLowerCase();
        const cat = row.children[2].textContent;
        const matchesSearch = name.includes(term) || cat.toLowerCase().includes(term);
        const matchesCategory = activeCategory === 'all' || cat === activeCategory;
        row.style.display = (matchesSearch && matchesCategory) ? '' : 'none';
    });
}

document.getElementById('itemSearch').addEventListener('input', applyItemFilters);

document.querySelectorAll('#categoryFilter a').forEach(function (link) {
    link.addEventListener('click', function (e) {
        e.preventDefault();
        document.querySelectorAll('#categoryFilter a').forEach(a => a.classList.remove('active'));
        this.classList.add('active');
        activeCategory = this.dataset.cat;
        applyItemFilters();
    });
});
</script>

<?php include 'admin_footer.php'; ?>
