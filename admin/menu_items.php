<?php
require_once __DIR__ . '/admin_init.php';

const ITEM_UPLOAD_DIR = __DIR__ . '/../uploads/';
const ITEM_MAX_IMAGE_BYTES = 5 * 1024 * 1024;

/**
 * Validates and stores an uploaded item photo.
 * Returns [filename|null, error|null]; [null, null] when no file was chosen.
 */
function save_item_image($field) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $file = $_FILES[$field];
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > ITEM_MAX_IMAGE_BYTES) {
        return [null, 'The image is too large. Please choose one under 5 MB.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'The image could not be uploaded. Please try again.'];
    }
    // Trust the file's real content (its first bytes), not its name.
    $ext = detect_image_type($file['tmp_name']);
    if ($ext === 'heic') {
        return [null, 'HEIC/HEIF photos (iPhone) cannot be shown in most browsers. Please save it as JPG and upload again.'];
    }
    if ($ext === null) {
        return [null, 'That file is not a supported image. Use JPG, PNG, WEBP, GIF, BMP, AVIF or ICO.'];
    }
    $name = 'item_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], ITEM_UPLOAD_DIR . $name)) {
        return [null, 'The image could not be saved. Make sure the uploads folder is writable.'];
    }
    return [$name, null];
}

/**
 * Returns the file extension for a browser-displayable image, judged by its
 * magic bytes: jpg, png, gif, webp, bmp, avif, ico; 'heic' for HEIC/HEIF;
 * null for anything else. SVG is refused on purpose: it can carry scripts.
 */
function detect_image_type($path) {
    $head = @file_get_contents($path, false, null, 0, 32);
    if ($head === false || strlen($head) < 12) return null;
    if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) return 'jpg';
    if (strncmp($head, "\x89PNG\r\n\x1A\n", 8) === 0) return 'png';
    if (strncmp($head, 'GIF87a', 6) === 0 || strncmp($head, 'GIF89a', 6) === 0) return 'gif';
    if (strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP') return 'webp';
    if (strncmp($head, 'BM', 2) === 0) return 'bmp';
    if (strncmp($head, "\x00\x00\x01\x00", 4) === 0) return 'ico';
    if (substr($head, 4, 4) === 'ftyp') {
        $brands = substr($head, 8, 4) . substr($head, 16, 16);
        if (strpos($brands, 'avif') !== false || strpos($brands, 'avis') !== false) return 'avif';
        foreach (['heic', 'heix', 'hevc', 'mif1', 'msf1', 'heif'] as $b) {
            if (strpos($brands, $b) !== false) return 'heic';
        }
    }
    return null;
}

/** Removes an uploaded item photo from disk once no menu item uses it any more. */
function remove_unused_item_image($conn, $image) {
    if (!is_string($image) || !preg_match('/^item_[A-Za-z0-9_]+\.(jpe?g|png|webp|gif|bmp|avif|ico)$/', $image)) {
        return; // seeded photos (menu_XX.jpg) and external URLs are left alone
    }
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM menu_items WHERE image = ?");
    $stmt->bind_param("s", $image);
    $stmt->execute();
    $inUse = (int) $stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    if ($inUse === 0 && is_file(ITEM_UPLOAD_DIR . $image)) {
        @unlink(ITEM_UPLOAD_DIR . $image);
    }
}

function find_menu_item($conn, $id) {
    $stmt = $conn->prepare("SELECT * FROM menu_items WHERE item_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

$errors = [];
$form = null;          // values shown in the modal when the server opens it
$open_modal = false;

// ---------- Add / update ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_item'])) {
    $item_id = (int) ($_POST['item_id'] ?? 0);
    $form = [
        'item_id' => $item_id,
        'category_id' => (int) ($_POST['category_id'] ?? 0),
        'item_name' => trim($_POST['item_name'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'price' => trim($_POST['price'] ?? ''),
        'availability' => ($_POST['availability'] ?? '') === 'unavailable' ? 'unavailable' : 'available',
        'image' => '',
    ];
    $existing = $item_id > 0 ? find_menu_item($conn, $item_id) : null;
    if ($existing) {
        $form['image'] = $existing['image'];
    }

    if (!admin_csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif ($item_id > 0 && !$existing) {
        admin_flash('error', 'That menu item no longer exists.');
        admin_redirect('menu_items.php');
    } else {
        $stmt = $conn->prepare("SELECT 1 FROM categories WHERE category_id = ?");
        $stmt->bind_param("i", $form['category_id']);
        $stmt->execute();
        $categoryExists = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();

        if (!$categoryExists) $errors[] = 'Please choose a category.';
        if ($form['item_name'] === '') $errors[] = 'Item name is required.';
        elseif (mb_strlen($form['item_name']) > 100) $errors[] = 'Item name must be 100 characters or fewer.';
        if (mb_strlen($form['description']) > 255) $errors[] = 'Description must be 255 characters or fewer.';
        if (!is_numeric($form['price']) || (float) $form['price'] <= 0) $errors[] = 'Price must be greater than 0.';
        elseif ((float) $form['price'] > 99999) $errors[] = 'Price looks too high.';
    }

    $new_image = null;
    if (!$errors) {
        list($new_image, $uploadError) = save_item_image('image');
        if ($uploadError) $errors[] = $uploadError;
    }

    if (!$errors) {
        $price = round((float) $form['price'], 2);
        if ($item_id > 0) {
            if ($new_image !== null) {
                $stmt = $conn->prepare("UPDATE menu_items SET category_id=?, item_name=?, description=?, price=?, availability=?, image=? WHERE item_id=?");
                $stmt->bind_param("issdssi", $form['category_id'], $form['item_name'], $form['description'], $price, $form['availability'], $new_image, $item_id);
            } else {
                $stmt = $conn->prepare("UPDATE menu_items SET category_id=?, item_name=?, description=?, price=?, availability=? WHERE item_id=?");
                $stmt->bind_param("issdsi", $form['category_id'], $form['item_name'], $form['description'], $price, $form['availability'], $item_id);
            }
            $stmt->execute();
            $stmt->close();
            if ($new_image !== null) {
                remove_unused_item_image($conn, $existing['image']);
            }
            admin_flash('success', '"' . $form['item_name'] . '" was updated successfully.');
        } else {
            // New item with no upload: use a public food photo looked up by name.
            $image = $new_image ?? 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($form['item_name']) . '.jpg';
            $stmt = $conn->prepare("INSERT INTO menu_items (category_id, item_name, description, price, availability, image) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issdss", $form['category_id'], $form['item_name'], $form['description'], $price, $form['availability'], $image);
            $stmt->execute();
            $stmt->close();
            admin_flash('success', '"' . $form['item_name'] . '" was added to the menu.');
        }
        admin_redirect('menu_items.php');
    }
    $open_modal = true; // validation failed: show the form again with what was typed
}

// ---------- Delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_item'])) {
    if (!admin_csrf_valid()) {
        admin_flash('error', 'Your session expired. Please try again.');
        admin_redirect('menu_items.php');
    }
    $item = find_menu_item($conn, (int) $_POST['delete_item']);
    if ($item) {
        $stmt = $conn->prepare("DELETE FROM menu_items WHERE item_id = ?");
        $stmt->bind_param("i", $item['item_id']);
        $stmt->execute();
        $stmt->close();
        remove_unused_item_image($conn, $item['image']);
        admin_flash('success', '"' . $item['item_name'] . '" was deleted.');
    } else {
        admin_flash('error', 'That menu item was already deleted.');
    }
    admin_redirect('menu_items.php');
}

// ---------- Edit link (also works without JavaScript) ----------
if (!$open_modal && isset($_GET['edit'])) {
    $form = find_menu_item($conn, (int) $_GET['edit']);
    if (!$form) {
        admin_flash('error', 'That menu item no longer exists.');
        admin_redirect('menu_items.php');
    }
    $open_modal = true;
}

$page_title = "Menu Items";
include 'admin_header.php';

$categories = $conn->query("SELECT * FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

$total_rows = (int) $conn->query("SELECT COUNT(*) AS c FROM menu_items")->fetch_assoc()['c'];
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$items = $conn->query("SELECT mi.*, c.category_name FROM menu_items mi JOIN categories c ON mi.category_id = c.category_id ORDER BY mi.item_id DESC LIMIT $perPage OFFSET $offset");

$is_edit = $form && (int) $form['item_id'] > 0;
$preview_url = ($form && $form['image'] !== '') ? itemImageUrl($form['image'], '../uploads/') : '../assets/img/placeholder.svg';
$close_url = admin_url_without('menu_items.php');
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-bowl-food"></i> Manage Menu Items</h2>

<button type="button" class="btn" style="margin-bottom:20px;" id="addItemBtn"><i class="fa-solid fa-plus"></i> Add New Item</button>

<div class="modal-overlay<?php echo $open_modal ? ' show' : ''; ?>" id="itemModal" data-close-url="<?php echo htmlspecialchars($close_url); ?>" role="dialog" aria-modal="true" aria-labelledby="itemModalTitle">
    <div class="modal-box">
        <button type="button" class="modal-close" data-modal-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        <div class="form-wrapper">
            <h3 style="margin-bottom:14px;" id="itemModalTitle"><?php echo $is_edit ? 'Edit Item' : 'Add New Item'; ?></h3>

            <div class="modal-errors" id="itemErrors">
                <?php foreach ($errors as $e): ?>
                    <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($e); ?></div>
                <?php endforeach; ?>
            </div>

            <form method="POST" enctype="multipart/form-data" id="itemForm" class="admin-modal-form" novalidate>
                <?php echo admin_csrf_field(); ?>
                <input type="hidden" name="save_item" value="1">
                <input type="hidden" name="item_id" value="<?php echo (int) ($form['item_id'] ?? 0); ?>">

                <div class="img-picker" id="itemImagePicker">
                    <div class="img-picker-frame">
                        <img src="<?php echo htmlspecialchars($preview_url); ?>" data-original="<?php echo htmlspecialchars($preview_url); ?>" alt="Item photo preview" class="img-picker-preview" onerror="this.onerror=null;this.src='../assets/img/placeholder.svg'">
                        <span class="img-picker-badge" data-badge><?php echo $is_edit ? 'Current photo' : 'No photo yet'; ?></span>
                    </div>
                    <div class="img-picker-body">
                        <label class="img-picker-drop">
                            <input type="file" name="image" accept="image/*">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <strong data-label><?php echo $is_edit ? 'Change photo' : 'Upload photo'; ?></strong>
                            <span>JPG, PNG, WEBP, GIF, BMP, AVIF &middot; max 5 MB</span>
                        </label>
                        <p class="img-picker-note" data-note><?php echo $is_edit ? 'Leave empty to keep the current photo.' : 'Optional: without a photo, one is looked up by the item name.'; ?></p>
                        <button type="button" class="img-picker-reset" data-reset hidden><i class="fa-solid fa-rotate-left"></i> Undo new photo</button>
                    </div>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="f_item_name">Item Name</label>
                        <input type="text" id="f_item_name" name="item_name" maxlength="100" required value="<?php echo htmlspecialchars($form['item_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_category">Category</label>
                        <select name="category_id" id="f_category" required>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?php echo $c['category_id']; ?>" <?php echo ($form && (int) $form['category_id'] === (int) $c['category_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['category_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="f_description">Description</label>
                    <textarea name="description" id="f_description" rows="2" maxlength="255"><?php echo htmlspecialchars($form['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label for="f_price">Price (₹)</label>
                        <input type="number" step="0.01" min="0.01" name="price" id="f_price" required value="<?php echo htmlspecialchars((string) ($form['price'] ?? '')); ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_availability">Availability</label>
                        <select name="availability" id="f_availability">
                            <option value="available" <?php echo ($form['availability'] ?? '') !== 'unavailable' ? 'selected' : ''; ?>>Available</option>
                            <option value="unavailable" <?php echo ($form['availability'] ?? '') === 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                        </select>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="submit" class="btn" data-submit><i class="fa-solid fa-floppy-disk"></i> <span data-submit-text><?php echo $is_edit ? 'Update Item' : 'Add Item'; ?></span></button>
                    <a href="<?php echo htmlspecialchars($close_url); ?>" class="btn btn-cancel" data-modal-close>Cancel</a>
                </div>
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
    <?php foreach ($categories as $c): ?>
    <a href="#" data-cat="<?php echo htmlspecialchars($c['category_name']); ?>"><?php echo htmlspecialchars($c['category_name']); ?></a>
    <?php endforeach; ?>
</div>

<div class="table-wrapper">
    <table id="itemTable">
        <tr><th>Image</th><th>Name</th><th>Category</th><th>Price</th><th>Status</th><th>Action</th></tr>
        <?php if ($total_rows === 0): ?>
        <tr><td colspan="6" style="text-align:center; color:var(--muted);">No menu items yet. Click "Add New Item" to create one.</td></tr>
        <?php endif; ?>
        <?php while ($item = $items->fetch_assoc()):
            $img_url = itemImageUrl($item['image'], '../uploads/');
            $edit_data = [
                'item_id' => (int) $item['item_id'],
                'category_id' => (int) $item['category_id'],
                'item_name' => $item['item_name'],
                'description' => (string) $item['description'],
                'price' => $item['price'],
                'availability' => $item['availability'],
                'image_url' => $img_url,
            ];
        ?>
        <tr>
            <td><img loading="lazy" decoding="async" src="<?php echo htmlspecialchars($img_url); ?>" alt="" class="admin-thumb" onerror="this.onerror=null;this.src='../assets/img/placeholder.svg'"></td>
            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
            <td><?php echo htmlspecialchars($item['category_name']); ?></td>
            <td>₹<?php echo number_format($item['price'], 2); ?></td>
            <td><span class="status-pill status-<?php echo $item['availability']; ?>"><?php echo ucfirst($item['availability']); ?></span></td>
            <td class="admin-actions">
                <a href="<?php echo htmlspecialchars($close_url . (strpos($close_url, '?') !== false ? '&' : '?') . 'edit=' . $item['item_id']); ?>" class="btn btn-sm js-edit-item" data-item="<?php echo htmlspecialchars(json_encode($edit_data), ENT_QUOTES); ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                <form method="POST" class="inline-form">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="delete_item" value="<?php echo $item['item_id']; ?>">
                    <button type="submit" class="btn btn-sm btn-danger confirm-delete" data-confirm="Delete &quot;<?php echo htmlspecialchars($item['item_name']); ?>&quot;? It will also be removed from past order details."><i class="fa-solid fa-trash"></i> Delete</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('itemModal');
    var form = document.getElementById('itemForm');
    var picker = document.getElementById('itemImagePicker');
    var title = document.getElementById('itemModalTitle');

    function fill(data) {
        var isEdit = !!(data && data.item_id);
        form.item_id.value = isEdit ? data.item_id : 0;
        form.item_name.value = isEdit ? data.item_name : '';
        form.description.value = isEdit ? data.description : '';
        form.price.value = isEdit ? data.price : '';
        form.availability.value = isEdit ? data.availability : 'available';
        if (isEdit) form.category_id.value = String(data.category_id);
        else form.category_id.selectedIndex = 0;
        title.textContent = isEdit ? 'Edit Item' : 'Add New Item';
        form.querySelector('[data-submit-text]').textContent = isEdit ? 'Update Item' : 'Add Item';
        document.getElementById('itemErrors').innerHTML = '';
        AdminUI.setImagePicker(picker, isEdit ? data.image_url : '', isEdit);
    }

    document.getElementById('addItemBtn').addEventListener('click', function () {
        fill(null);
        AdminUI.openModal(modal);
    });

    document.querySelectorAll('.js-edit-item').forEach(function (link) {
        link.addEventListener('click', function (e) {
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
            e.preventDefault();
            fill(JSON.parse(link.dataset.item));
            AdminUI.openModal(modal);
        });
    });

    var activeCategory = 'all';
    function applyItemFilters() {
        var term = document.getElementById('itemSearch').value.trim().toLowerCase();
        document.querySelectorAll('#itemTable tr:not(:first-child)').forEach(function (row) {
            if (row.children.length < 3) return;
            var name = row.children[1].textContent.toLowerCase();
            var cat = row.children[2].textContent;
            var matchesSearch = name.includes(term) || cat.toLowerCase().includes(term);
            var matchesCategory = activeCategory === 'all' || cat === activeCategory;
            row.style.display = (matchesSearch && matchesCategory) ? '' : 'none';
        });
    }
    document.getElementById('itemSearch').addEventListener('input', applyItemFilters);
    document.querySelectorAll('#categoryFilter a').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelectorAll('#categoryFilter a').forEach(function (a) { a.classList.remove('active'); });
            this.classList.add('active');
            activeCategory = this.dataset.cat;
            applyItemFilters();
        });
    });
});
</script>

<?php include 'admin_footer.php'; ?>
