<?php
$pageTitle = "Transactions";
require_once 'includes/header.php';
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// Determine action (stock in/out/list)
$action = $_GET['action'] ?? 'list';
$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? 'in'; // 'in' or 'out'
    $product_id = (int)$_POST['product_id'];
    $quantity = (int)$_POST['quantity'];
    $reference = trim($_POST['reference']);
    $notes = trim($_POST['notes']);

    // Validate
    $errors = [];
    if ($product_id <= 0) $errors[] = 'Invalid product.';
    if ($quantity <= 0) $errors[] = 'Quantity must be positive.';

    if (empty($errors)) {
        // Fetch product current quantity
        $prodStmt = $db->prepare("SELECT name, quantity FROM products WHERE id = ?");
        $prodStmt->execute([$product_id]);
        $product = $prodStmt->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            setFlash('danger', 'Product not found.');
        } else {
            $current_qty = $product['quantity'];
            $new_qty = $type === 'in' ? $current_qty + $quantity : $current_qty - $quantity;

            if ($type === 'out' && $new_qty < 0) {
                setFlash('danger', 'Insufficient stock. Current quantity: ' . $current_qty);
            } else {
                // Begin transaction
                $db->beginTransaction();
                try {
                    // Update product quantity
                    $updateStmt = $db->prepare("UPDATE products SET quantity = ? WHERE id = ?");
                    $updateStmt->execute([$new_qty, $product_id]);

                    // Record transaction
                    $transStmt = $db->prepare("INSERT INTO transactions (product_id, transaction_type, quantity, previous_quantity, new_quantity, reference, notes, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $transStmt->execute([$product_id, $type, $quantity, $current_qty, $new_qty, $reference, $notes, $_SESSION['user_id']]);

                    $db->commit();
                    setFlash('success', "Stock {$type} for {$product['name']} recorded. New quantity: {$new_qty}");
                } catch (Exception $e) {
                    $db->rollBack();
                    setFlash('danger', 'Error recording transaction: ' . $e->getMessage());
                }
            }
        }
    } else {
        foreach ($errors as $error) setFlash('danger', $error);
    }

    header('Location: transactions.php');
    exit();
}

// Fetch filter parameters
$filter_type = $_GET['filter_type'] ?? '';
$filter_product = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';

// Build query
$query = "SELECT t.*, p.name as product_name, p.sku, u.username 
          FROM transactions t 
          JOIN products p ON t.product_id = p.id 
          LEFT JOIN users u ON t.user_id = u.id 
          WHERE 1=1";
$params = [];

if (!empty($filter_type)) {
    $query .= " AND t.transaction_type = ?";
    $params[] = $filter_type;
}
if ($filter_product > 0) {
    $query .= " AND t.product_id = ?";
    $params[] = $filter_product;
}
if (!empty($filter_date_from)) {
    $query .= " AND DATE(t.created_at) >= ?";
    $params[] = $filter_date_from;
}
if (!empty($filter_date_to)) {
    $query .= " AND DATE(t.created_at) <= ?";
    $params[] = $filter_date_to;
}

$query .= " ORDER BY t.created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Fetch products for dropdown
$products = $db->query("SELECT id, name, sku, quantity FROM products ORDER BY name")->fetchAll();
?>

<div class="row mb-3">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center">
            <h2>Inventory Transactions</h2>
            <div>
                <a href="?action=in" class="btn btn-success"><i class="bi bi-arrow-down-circle"></i> Stock In</a>
                <a href="?action=out" class="btn btn-warning"><i class="bi bi-arrow-up-circle"></i> Stock Out</a>
                <a href="transactions.php" class="btn btn-outline-secondary"><i class="bi bi-list"></i> View All</a>
            </div>
        </div>
    </div>
</div>

<?php if ($action === 'in' || $action === 'out'): ?>
<!-- Stock In/Out Form -->
<div class="card shadow-sm mb-4">
    <div class="card-header">
        <h5 class="mb-0"><?php echo $action === 'in' ? 'Stock In' : 'Stock Out'; ?></h5>
    </div>
    <div class="card-body">
        <?php echo displayFlashMessages(); ?>
        <form method="POST" class="row g-3">
            <input type="hidden" name="type" value="<?php echo $action; ?>">
            <div class="col-md-4">
                <label for="product_id" class="form-label">Product *</label>
                <select class="form-select" id="product_id" name="product_id" required>
                    <option value="">-- Select Product --</option>
                    <?php foreach ($products as $p): ?>
                    <option value="<?php echo $p['id']; ?>" <?php echo ($product_id == $p['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($p['name']); ?> (SKU: <?php echo $p['sku']; ?>) - Current: <?php echo $p['quantity']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="quantity" class="form-label">Quantity *</label>
                <input type="number" class="form-control" id="quantity" name="quantity" min="1" required>
            </div>
            <div class="col-md-3">
                <label for="reference" class="form-label">Reference (e.g., PO#123)</label>
                <input type="text" class="form-control" id="reference" name="reference">
            </div>
            <div class="col-md-12">
                <label for="notes" class="form-label">Notes</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">Record Transaction</button>
                <a href="transactions.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<!-- Transaction List with Filters -->
<div class="card shadow-sm">
    <div class="card-header">
        <h5 class="mb-0">Transaction History</h5>
    </div>
    <div class="card-body">
        <!-- Filter Form -->
        <form method="GET" class="row g-3 mb-4">
            <div class="col-md-2">
                <label class="form-label">Type</label>
                <select name="filter_type" class="form-select">
                    <option value="">All</option>
                    <option value="in" <?php echo $filter_type === 'in' ? 'selected' : ''; ?>>Stock In</option>
                    <option value="out" <?php echo $filter_type === 'out' ? 'selected' : ''; ?>>Stock Out</option>
                    <option value="adjustment" <?php echo $filter_type === 'adjustment' ? 'selected' : ''; ?>>Adjustment</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Product</label>
                <select name="product_id" class="form-select">
                    <option value="">All Products</option>
                    <?php foreach ($products as $p): ?>
                    <option value="<?php echo $p['id']; ?>" <?php echo ($filter_product == $p['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($p['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo $filter_date_from; ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo $filter_date_to; ?>">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary me-2">Filter</button>
                <a href="transactions.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover" id="transactionsTable">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Product</th>
                        <th>SKU</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Previous Qty</th>
                        <th>New Qty</th>
                        <th>Reference</th>
                        <th>User</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?php echo date('Y-m-d H:i', strtotime($t['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars($t['product_name']); ?></td>
                        <td><?php echo $t['sku']; ?></td>
                        <td>
                            <span class="badge bg-<?php echo $t['transaction_type'] == 'in' ? 'success' : ($t['transaction_type'] == 'out' ? 'danger' : 'warning'); ?>">
                                <?php echo ucfirst($t['transaction_type']); ?>
                            </span>
                        </td>
                        <td><?php echo $t['quantity']; ?></td>
                        <td><?php echo $t['previous_quantity']; ?></td>
                        <td><?php echo $t['new_quantity']; ?></td>
                        <td><?php echo htmlspecialchars($t['reference']); ?></td>
                        <td><?php echo $t['username'] ?: 'System'; ?></td>
                        <td><?php echo htmlspecialchars($t['notes']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
$(document).ready(function() {
    $('#transactionsTable').DataTable({
        order: [[0, 'desc']],
        pageLength: 25
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>