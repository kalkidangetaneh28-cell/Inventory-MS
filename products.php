<?php
$pageTitle = "Products";
require_once 'includes/header.php';

$database = new Database();
$db = $database->getConnection();

// Handle search and filter
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$low_stock = $_GET['low_stock'] ?? '';

$query = "SELECT p.*, c.name as category_name, s.name as supplier_name 
          FROM products p 
          LEFT JOIN categories c ON p.category_id = c.id 
          LEFT JOIN suppliers s ON p.supplier_id = s.id 
          WHERE 1=1";

$params = [];

if (!empty($search)) {
    $query .= " AND (p.name LIKE :search OR p.sku LIKE :search OR p.description LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($category)) {
    $query .= " AND p.category_id = :category";
    $params[':category'] = $category;
}

if ($low_stock === '1') {
    $query .= " AND p.quantity <= p.min_stock_level";
}

$query .= " ORDER BY p.name ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get categories for filter
$categories = $db->query("SELECT * FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2>Products Management</h2>
    <div>
        <a href="add_product.php" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Add Product
        </a>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
            <i class="bi bi-upload"></i> Import
        </button>
    </div>
</div>

<!-- Filter Form -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <input type="text" class="form-control" name="search" placeholder="Search products..." 
                       value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-3">
                <select class="form-select" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>" <?php echo $category == $cat['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="low_stock" value="1" 
                           id="lowStock" <?php echo $low_stock === '1' ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="lowStock">
                        Show Low Stock Only
                    </label>
                </div>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Product Name</th>
                        <th>Category</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Cost</th>
                        <th>Stock Value</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): 
                        $stock_value = $product['quantity'] * $product['cost'];
                        $stock_percentage = ($product['quantity'] / $product['max_stock_level']) * 100;
                    ?>
                    <tr>
                        <td><strong><?php echo $product['sku']; ?></strong></td>
                        <td>
                            <strong><?php echo htmlspecialchars($product['name']); ?></strong><br>
                            <small class="text-muted"><?php echo substr($product['description'] ?? '', 0, 50); ?>...</small>
                        </td>
                        <td><?php echo $product['category_name']; ?></td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="progress flex-grow-1" style="height: 10px;">
                                    <div class="progress-bar bg-<?php 
                                        echo $stock_percentage > 70 ? 'success' : 
                                               ($stock_percentage > 30 ? 'warning' : 'danger');
                                    ?>" style="width: <?php echo min($stock_percentage, 100); ?>%"></div>
                                </div>
                                <span class="ms-2"><?php echo $product['quantity']; ?></span>
                            </div>
                        </td>
                        <td>$<?php echo number_format($product['price'], 2); ?></td>
                        <td>$<?php echo number_format($product['cost'], 2); ?></td>
                        <td>$<?php echo number_format($stock_value, 2); ?></td>
                        <td>
                            <?php if ($product['quantity'] == 0): ?>
                                <span class="badge bg-danger">Out of Stock</span>
                            <?php elseif ($product['quantity'] <= $product['min_stock_level']): ?>
                                <span class="badge bg-warning">Low Stock</span>
                            <?php else: ?>
                                <span class="badge bg-success">In Stock</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="edit_product.php?id=<?php echo $product['id']; ?>" 
                                   class="btn btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <a href="transactions.php?product_id=<?php echo $product['id']; ?>" 
                                   class="btn btn-outline-info" title="View Transactions">
                                    <i class="bi bi-clock-history"></i>
                                </a>
                                <?php if (hasPermission('manager')): ?>
                                <a href="delete_product.php?id=<?php echo $product['id']; ?>" 
                                   class="btn btn-outline-danger" title="Delete"
                                   onclick="return confirm('Are you sure?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import Products</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="import_products.php" method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="csvFile" class="form-label">Choose CSV File</label>
                        <input type="file" class="form-control" id="csvFile" name="csv_file" accept=".csv" required>
                        <small class="text-muted">Download <a href="sample_products.csv">sample CSV file</a></small>
                    </div>
                    <button type="submit" class="btn btn-primary">Upload and Import</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>