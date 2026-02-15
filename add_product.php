<?php
$pageTitle = "Add Product";
require_once 'includes/header.php';
require_once 'config/database.php';

if (!hasPermission('staff')) {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Generate SKU
function generateSKU() {
    return 'PROD-' . strtoupper(uniqid());
}

$categories = $db->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$suppliers = $db->query("SELECT * FROM suppliers ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $sku = trim($_POST['sku']);
    $category_id = $_POST['category_id'];
    $supplier_id = $_POST['supplier_id'];
    $description = trim($_POST['description']);
    $price = $_POST['price'];
    $cost = $_POST['cost'];
    $quantity = $_POST['quantity'];
    $min_stock = $_POST['min_stock_level'];
    $max_stock = $_POST['max_stock_level'];
    $location = trim($_POST['location']);
    $barcode = trim($_POST['barcode']);
    
    // Check if SKU exists
    $checkQuery = "SELECT id FROM products WHERE sku = :sku";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->bindParam(':sku', $sku);
    $checkStmt->execute();
    
    if ($checkStmt->rowCount() > 0) {
        $error = "SKU already exists. Please use a different SKU.";
    } else {
        // Insert product
        $query = "INSERT INTO products (name, sku, category_id, supplier_id, description, 
                  price, cost, quantity, min_stock_level, max_stock_level, location, barcode) 
                  VALUES (:name, :sku, :category_id, :supplier_id, :description, 
                  :price, :cost, :quantity, :min_stock, :max_stock, :location, :barcode)";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':sku', $sku);
        $stmt->bindParam(':category_id', $category_id);
        $stmt->bindParam(':supplier_id', $supplier_id);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':price', $price);
        $stmt->bindParam(':cost', $cost);
        $stmt->bindParam(':quantity', $quantity);
        $stmt->bindParam(':min_stock', $min_stock);
        $stmt->bindParam(':max_stock', $max_stock);
        $stmt->bindParam(':location', $location);
        $stmt->bindParam(':barcode', $barcode);
        
        if ($stmt->execute()) {
            $product_id = $db->lastInsertId();
            
            // Record initial transaction
            if ($quantity > 0) {
                $transQuery = "INSERT INTO transactions (product_id, transaction_type, quantity, 
                               previous_quantity, new_quantity, reference, notes, user_id) 
                               VALUES (:product_id, 'adjustment', :quantity, 0, :new_quantity, 
                               'Initial Stock', 'Product added to system', :user_id)";
                
                $transStmt = $db->prepare($transQuery);
                $transStmt->bindParam(':product_id', $product_id);
                $transStmt->bindParam(':quantity', $quantity);
                $transStmt->bindParam(':new_quantity', $quantity);
                $transStmt->bindParam(':user_id', $_SESSION['user_id']);
                $transStmt->execute();
            }
            
            $success = "Product added successfully!";
            $_POST = []; // Clear form
        } else {
            $error = "Error adding product. Please try again.";
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0">Add New Product</h4>
            </div>
            <div class="card-body">
                <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <form method="POST" id="productForm">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Product Name *</label>
                            <input type="text" class="form-control" id="name" name="name" 
                                   value="<?php echo $_POST['name'] ?? ''; ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="sku" class="form-label">SKU *</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="sku" name="sku" 
                                       value="<?php echo $_POST['sku'] ?? generateSKU(); ?>" required>
                                <button type="button" class="btn btn-outline-secondary" onclick="generateNewSKU()">
                                    <i class="bi bi-arrow-clockwise"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="category_id" class="form-label">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">-- Select Category --</option>
                                <?php foreach ($categories as $category): ?>
                                <option value="<?php echo $category['id']; ?>"
                                    <?php echo ($_POST['category_id'] ?? '') == $category['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="supplier_id" class="form-label">Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id">
                                <option value="">-- Select Supplier --</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>"
                                    <?php echo ($_POST['supplier_id'] ?? '') == $supplier['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($supplier['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?php echo $_POST['description'] ?? ''; ?></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="price" class="form-label">Selling Price *</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="price" name="price" 
                                       step="0.01" min="0" value="<?php echo $_POST['price'] ?? '0.00'; ?>" required>
                            </div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="cost" class="form-label">Cost Price *</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="cost" name="cost" 
                                       step="0.01" min="0" value="<?php echo $_POST['cost'] ?? '0.00'; ?>" required>
                            </div>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="quantity" class="form-label">Initial Quantity *</label>
                            <input type="number" class="form-control" id="quantity" name="quantity" 
                                   min="0" value="<?php echo $_POST['quantity'] ?? '0'; ?>" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="min_stock_level" class="form-label">Minimum Stock Level</label>
                            <input type="number" class="form-control" id="min_stock_level" name="min_stock_level" 
                                   min="0" value="<?php echo $_POST['min_stock_level'] ?? '10'; ?>">
                            <small class="text-muted">Alert when stock falls below this level</small>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="max_stock_level" class="form-label">Maximum Stock Level</label>
                            <input type="number" class="form-control" id="max_stock_level" name="max_stock_level" 
                                   min="0" value="<?php echo $_POST['max_stock_level'] ?? '100'; ?>">
                            <small class="text-muted">Maximum capacity for this product</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="location" class="form-label">Location</label>
                            <input type="text" class="form-control" id="location" name="location" 
                                   value="<?php echo $_POST['location'] ?? ''; ?>">
                            <small class="text-muted">e.g., Aisle 3, Shelf B</small>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="barcode" class="form-label">Barcode</label>
                            <input type="text" class="form-control" id="barcode" name="barcode" 
                                   value="<?php echo $_POST['barcode'] ?? ''; ?>">
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="generateBarcode()">
                                Generate Barcode
                            </button>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="products.php" class="btn btn-secondary me-md-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Add Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function generateNewSKU() {
    document.getElementById('sku').value = 'PROD-' + Math.random().toString(36).substr(2, 9).toUpperCase();
}

function generateBarcode() {
    // Generate a simple barcode number (in real app, use proper barcode generation)
    const barcode = 'BC' + Math.floor(1000000000 + Math.random() * 9000000000);
    document.getElementById('barcode').value = barcode;
}
</script>

<?php require_once 'includes/footer.php'; ?>