<?php
$pageTitle = "Edit Product";
require_once 'includes/header.php';
require_once 'config/database.php';

if (!hasPermission('staff')) {
    setFlash('danger', 'You do not have permission to edit products.');
    header('Location: index.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get product ID from URL
$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($product_id <= 0) {
    setFlash('danger', 'Invalid product ID.');
    header('Location: products.php');
    exit();
}

// Fetch product details
$stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    setFlash('danger', 'Product not found.');
    header('Location: products.php');
    exit();
}

// Fetch categories and suppliers
$categories = $db->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$suppliers = $db->query("SELECT * FROM suppliers ORDER BY name")->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $sku = trim($_POST['sku']);
    $category_id = $_POST['category_id'] ? (int)$_POST['category_id'] : null;
    $supplier_id = $_POST['supplier_id'] ? (int)$_POST['supplier_id'] : null;
    $description = trim($_POST['description']);
    $price = (float)$_POST['price'];
    $cost = (float)$_POST['cost'];
    $quantity = (int)$_POST['quantity'];
    $min_stock = (int)$_POST['min_stock_level'];
    $max_stock = (int)$_POST['max_stock_level'];
    $location = trim($_POST['location']);
    $barcode = trim($_POST['barcode']);

    // Validation
    $errors = [];
    if (empty($name)) $errors[] = 'Product name is required.';
    if (empty($sku)) $errors[] = 'SKU is required.';
    if ($price < 0) $errors[] = 'Price must be non-negative.';
    if ($cost < 0) $errors[] = 'Cost must be non-negative.';
    if ($quantity < 0) $errors[] = 'Quantity must be non-negative.';
    if ($min_stock < 0) $errors[] = 'Min stock level must be non-negative.';
    if ($max_stock < 0) $errors[] = 'Max stock level must be non-negative.';

    // Check if SKU already exists (excluding current product)
    $checkStmt = $db->prepare("SELECT id FROM products WHERE sku = ? AND id != ?");
    $checkStmt->execute([$sku, $product_id]);
    if ($checkStmt->rowCount() > 0) {
        $errors[] = 'SKU already exists. Please use a different SKU.';
    }

    if (empty($errors)) {
        // Begin transaction to handle stock adjustment
        $db->beginTransaction();
        try {
            // Update product
            $updateStmt = $db->prepare("
                UPDATE products SET
                    name = ?, sku = ?, category_id = ?, supplier_id = ?, description = ?,
                    price = ?, cost = ?, quantity = ?, min_stock_level = ?, max_stock_level = ?,
                    location = ?, barcode = ?
                WHERE id = ?
            ");
            $updateStmt->execute([
                $name, $sku, $category_id, $supplier_id, $description,
                $price, $cost, $quantity, $min_stock, $max_stock,
                $location, $barcode, $product_id
            ]);

            // Record stock adjustment if quantity changed
            $old_qty = $product['quantity'];
            if ($old_qty != $quantity) {
                $change = $quantity - $old_qty;
                $transStmt = $db->prepare("
                    INSERT INTO transactions
                        (product_id, transaction_type, quantity, previous_quantity, new_quantity, reference, notes, user_id)
                    VALUES (?, 'adjustment', ?, ?, ?, 'Manual adjustment', ?, ?)
                ");
                $transStmt->execute([
                    $product_id,
                    abs($change),
                    $old_qty,
                    $quantity,
                    ($change > 0 ? 'Stock increased' : 'Stock decreased'),
                    $_SESSION['user_id']
                ]);
            }

            $db->commit();
            setFlash('success', 'Product updated successfully.');
            header('Location: products.php');
            exit();
        } catch (Exception $e) {
            $db->rollBack();
            setFlash('danger', 'Error updating product: ' . $e->getMessage());
        }
    } else {
        foreach ($errors as $error) {
            setFlash('danger', $error);
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0">Edit Product: <?php echo htmlspecialchars($product['name']); ?></h4>
            </div>
            <div class="card-body">
                <?php echo displayFlashMessages(); ?>

                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Product Name *</label>
                            <input type="text" class="form-control" id="name" name="name"
                                   value="<?php echo htmlspecialchars($_POST['name'] ?? $product['name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="sku" class="form-label">SKU *</label>
                            <input type="text" class="form-control" id="sku" name="sku"
                                   value="<?php echo htmlspecialchars($_POST['sku'] ?? $product['sku']); ?>" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="category_id" class="form-label">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">-- Select Category --</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>"
                                    <?php echo ($_POST['category_id'] ?? $product['category_id']) == $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="supplier_id" class="form-label">Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id">
                                <option value="">-- Select Supplier --</option>
                                <?php foreach ($suppliers as $sup): ?>
                                <option value="<?php echo $sup['id']; ?>"
                                    <?php echo ($_POST['supplier_id'] ?? $product['supplier_id']) == $sup['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sup['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($_POST['description'] ?? $product['description']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="price" class="form-label">Selling Price *</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="price" name="price"
                                       step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['price'] ?? $product['price']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="cost" class="form-label">Cost Price *</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="cost" name="cost"
                                       step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['cost'] ?? $product['cost']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="quantity" class="form-label">Current Quantity *</label>
                            <input type="number" class="form-control" id="quantity" name="quantity"
                                   min="0" value="<?php echo htmlspecialchars($_POST['quantity'] ?? $product['quantity']); ?>" required>
                            <small class="text-muted">Previous: <?php echo $product['quantity']; ?></small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="min_stock_level" class="form-label">Minimum Stock Level</label>
                            <input type="number" class="form-control" id="min_stock_level" name="min_stock_level"
                                   min="0" value="<?php echo htmlspecialchars($_POST['min_stock_level'] ?? $product['min_stock_level']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="max_stock_level" class="form-label">Maximum Stock Level</label>
                            <input type="number" class="form-control" id="max_stock_level" name="max_stock_level"
                                   min="0" value="<?php echo htmlspecialchars($_POST['max_stock_level'] ?? $product['max_stock_level']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="location" class="form-label">Location</label>
                            <input type="text" class="form-control" id="location" name="location"
                                   value="<?php echo htmlspecialchars($_POST['location'] ?? $product['location']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="barcode" class="form-label">Barcode</label>
                            <input type="text" class="form-control" id="barcode" name="barcode"
                                   value="<?php echo htmlspecialchars($_POST['barcode'] ?? $product['barcode']); ?>">
                        </div>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="products.php" class="btn btn-secondary me-md-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>