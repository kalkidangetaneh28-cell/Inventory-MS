<?php
$pageTitle = "Dashboard";
require_once 'includes/header.php';

$database = new Database();
$db = $database->getConnection();

// Get statistics
$queries = [
    'total_products' => "SELECT COUNT(*) as count FROM products",
    'low_stock' => "SELECT COUNT(*) as count FROM products WHERE quantity <= min_stock_level",
    'out_of_stock' => "SELECT COUNT(*) as count FROM products WHERE quantity = 0",
    'total_value' => "SELECT SUM(quantity * cost) as value FROM products",
    'recent_transactions' => "SELECT t.*, p.name FROM transactions t 
                              JOIN products p ON t.product_id = p.id 
                              ORDER BY created_at DESC LIMIT 10"
];

$stats = [];
foreach ($queries as $key => $query) {
    $stmt = $db->query($query);
    $stats[$key] = $key === 'recent_transactions' ? $stmt->fetchAll(PDO::FETCH_ASSOC) : $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<div class="row">
    <!-- Statistics Cards -->
    <div class="col-md-3 mb-3">
        <div class="card text-white bg-primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="card-title">Total Products</h6>
                        <h2 class="mb-0"><?php echo $stats['total_products']['count']; ?></h2>
                    </div>
                    <i class="bi bi-box" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card text-white bg-warning h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="card-title">Low Stock</h6>
                        <h2 class="mb-0"><?php echo $stats['low_stock']['count']; ?></h2>
                    </div>
                    <i class="bi bi-exclamation-triangle" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card text-white bg-danger h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="card-title">Out of Stock</h6>
                        <h2 class="mb-0"><?php echo $stats['out_of_stock']['count']; ?></h2>
                    </div>
                    <i class="bi bi-x-circle" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card text-white bg-success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="card-title">Total Value</h6>
                        <h2 class="mb-0">$<?php echo number_format($stats['total_value']['value'] ?? 0, 2); ?></h2>
                    </div>
                    <i class="bi bi-cash-stack" style="font-size: 3rem;"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Recent Transactions</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>Type</th>
                                <th>Quantity</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['recent_transactions'] as $transaction): ?>
                            <tr>
                                <td><?php echo date('Y-m-d H:i', strtotime($transaction['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($transaction['name']); ?></td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $transaction['transaction_type'] == 'in' ? 'success' : 
                                               ($transaction['transaction_type'] == 'out' ? 'danger' : 'warning');
                                    ?>">
                                        <?php echo strtoupper($transaction['transaction_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo $transaction['quantity']; ?></td>
                                <td><?php echo $transaction['reference']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Quick Actions</h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="add_product.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Add New Product
                    </a>
                    <a href="transactions.php?action=stock_in" class="btn btn-success">
                        <i class="bi bi-arrow-down-circle"></i> Stock In
                    </a>
                    <a href="transactions.php?action=stock_out" class="btn btn-warning">
                        <i class="bi bi-arrow-up-circle"></i> Stock Out
                    </a>
                    <a href="reports.php" class="btn btn-info">
                        <i class="bi bi-printer"></i> Generate Report
                    </a>
                </div>
                
                <hr>
                
                <h6>Stock Alerts</h6>
                <div class="list-group">
                    <?php
                    $alertQuery = "SELECT * FROM products WHERE quantity <= min_stock_level ORDER BY quantity ASC LIMIT 5";
                    $alertStmt = $db->query($alertQuery);
                    $alerts = $alertStmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($alerts as $alert): ?>
                    <a href="edit_product.php?id=<?php echo $alert['id']; ?>" class="list-group-item list-group-item-action">
                        <div class="d-flex w-100 justify-content-between">
                            <h6 class="mb-1"><?php echo htmlspecialchars($alert['name']); ?></h6>
                            <small class="text-danger"><?php echo $alert['quantity']; ?> left</small>
                        </div>
                        <small>SKU: <?php echo $alert['sku']; ?></small>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>