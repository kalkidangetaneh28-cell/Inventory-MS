<?php
$pageTitle = "Reports";
require_once 'includes/header.php';
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// Get date range for reports (default last 30 days)
$end_date = date('Y-m-d');
$start_date = date('Y-m-d', strtotime('-30 days'));

if (isset($_GET['start_date']) && isset($_GET['end_date'])) {
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
}

// 1. Inventory Summary
$inv_summary = $db->query("
    SELECT 
        COUNT(*) as total_products,
        SUM(quantity) as total_units,
        SUM(quantity * cost) as total_cost_value,
        SUM(quantity * price) as total_retail_value,
        SUM(CASE WHEN quantity <= min_stock_level THEN 1 ELSE 0 END) as low_stock_count,
        SUM(CASE WHEN quantity = 0 THEN 1 ELSE 0 END) as out_of_stock_count
    FROM products
")->fetch();

// 2. Top selling products (by transaction quantity out)
$top_products = $db->prepare("
    SELECT 
        p.id, p.name, p.sku,
        SUM(t.quantity) as total_sold,
        COUNT(t.id) as transaction_count
    FROM transactions t
    JOIN products p ON t.product_id = p.id
    WHERE t.transaction_type = 'out' 
      AND DATE(t.created_at) BETWEEN ? AND ?
    GROUP BY p.id
    ORDER BY total_sold DESC
    LIMIT 10
");
$top_products->execute([$start_date, $end_date]);
$top_products = $top_products->fetchAll();

// 3. Recent transactions summary (daily totals)
$daily_totals = $db->prepare("
    SELECT 
        DATE(created_at) as date,
        SUM(CASE WHEN transaction_type = 'in' THEN quantity ELSE 0 END) as total_in,
        SUM(CASE WHEN transaction_type = 'out' THEN quantity ELSE 0 END) as total_out,
        COUNT(CASE WHEN transaction_type = 'in' THEN 1 END) as in_count,
        COUNT(CASE WHEN transaction_type = 'out' THEN 1 END) as out_count
    FROM transactions
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date DESC
");
$daily_totals->execute([$start_date, $end_date]);
$daily_totals = $daily_totals->fetchAll();

// 4. Category distribution
$category_stats = $db->query("
    SELECT 
        c.name as category,
        COUNT(p.id) as product_count,
        SUM(p.quantity) as total_quantity,
        SUM(p.quantity * p.cost) as total_value
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id
    GROUP BY c.id
    ORDER BY total_value DESC
")->fetchAll();

// 5. Low stock alert list
$low_stock = $db->query("
    SELECT p.*, c.name as category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.quantity <= p.min_stock_level
    ORDER BY p.quantity ASC
")->fetchAll();

// Prepare chart data
$chart_labels = [];
$chart_in = [];
$chart_out = [];
foreach (array_reverse($daily_totals) as $day) {
    $chart_labels[] = date('M d', strtotime($day['date']));
    $chart_in[] = $day['total_in'];
    $chart_out[] = $day['total_out'];
}
?>

<div class="row mb-3">
    <div class="col-12">
        <h2>Inventory Reports</h2>
    </div>
</div>

<!-- Date Range Filter -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label for="start_date" class="form-label">From Date</label>
                <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $start_date; ?>">
            </div>
            <div class="col-md-4">
                <label for="end_date" class="form-label">To Date</label>
                <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $end_date; ?>">
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-primary">Apply Range</button>
            </div>
        </form>
    </div>
</div>

<!-- Summary Cards -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card text-white bg-primary">
            <div class="card-body">
                <h6 class="card-title">Total Products</h6>
                <h2><?php echo $inv_summary['total_products']; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-white bg-success">
            <div class="card-body">
                <h6 class="card-title">Inventory Value (Cost)</h6>
                <h2>$<?php echo number_format($inv_summary['total_cost_value'], 2); ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-white bg-info">
            <div class="card-body">
                <h6 class="card-title">Retail Value</h6>
                <h2>$<?php echo number_format($inv_summary['total_retail_value'], 2); ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-white bg-warning">
            <div class="card-body">
                <h6 class="card-title">Low Stock Items</h6>
                <h2><?php echo $inv_summary['low_stock_count']; ?></h2>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Daily Activity Chart -->
    <div class="col-lg-8 mb-4">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0">Daily Stock Movement (<?php echo date('M d', strtotime($start_date)); ?> - <?php echo date('M d', strtotime($end_date)); ?>)</h5>
            </div>
            <div class="card-body">
                <canvas id="dailyChart" height="300"></canvas>
            </div>
        </div>
    </div>

    <!-- Category Distribution -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0">Category Value</h5>
            </div>
            <div class="card-body">
                <canvas id="categoryChart" height="300"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Top Selling Products -->
    <div class="col-md-6 mb-4">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0">Top Selling Products (<?php echo date('M d', strtotime($start_date)); ?> - <?php echo date('M d', strtotime($end_date)); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Total Sold</th>
                                <th>Transactions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_products as $p): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($p['name']); ?></td>
                                <td><?php echo $p['sku']; ?></td>
                                <td><?php echo $p['total_sold']; ?></td>
                                <td><?php echo $p['transaction_count']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($top_products)): ?>
                            <tr><td colspan="4" class="text-center">No sales in this period</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Low Stock Alert -->
    <div class="col-md-6 mb-4">
        <div class="card shadow-sm border-danger">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="bi bi-exclamation-triangle"></i> Low Stock Alert</h5>
            </div>
            <div class="card-body">
                <?php if ($low_stock): ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Current Qty</th>
                                <th>Min Level</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($low_stock as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['name']); ?></td>
                                <td><?php echo $item['category_name']; ?></td>
                                <td><?php echo $item['quantity']; ?></td>
                                <td><?php echo $item['min_stock_level']; ?></td>
                                <td>
                                    <?php if ($item['quantity'] == 0): ?>
                                        <span class="badge bg-danger">Out of Stock</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Low</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p class="text-muted">No low stock items.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Export/Print -->
<div class="row">
    <div class="col-12">
        <div class="btn-group">
            <button class="btn btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print Report</button>
            <a href="export_report.php?type=inventory&start=<?php echo $start_date; ?>&end=<?php echo $end_date; ?>" class="btn btn-outline-success"><i class="bi bi-file-excel"></i> Export CSV</a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Daily chart
    var ctx = document.getElementById('dailyChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [
                { label: 'Stock In', data: <?php echo json_encode($chart_in); ?>, borderColor: '#28a745', fill: false },
                { label: 'Stock Out', data: <?php echo json_encode($chart_out); ?>, borderColor: '#dc3545', fill: false }
            ]
        },
        options: { responsive: true }
    });

    // Category chart (pie)
    var ctx2 = document.getElementById('categoryChart').getContext('2d');
    var categories = <?php 
        $cat_names = [];
        $cat_values = [];
        foreach ($category_stats as $cat) {
            if ($cat['total_value'] > 0) {
                $cat_names[] = $cat['category'] ?: 'Uncategorized';
                $cat_values[] = $cat['total_value'];
            }
        }
        echo json_encode(['labels' => $cat_names, 'values' => $cat_values]);
    ?>;
    new Chart(ctx2, {
        type: 'doughnut',
        data: {
            labels: categories.labels,
            datasets: [{
                data: categories.values,
                backgroundColor: ['#4361ee', '#3a0ca3', '#7209b7', '#f72585', '#4cc9f0', '#4895ef', '#560bad']
            }]
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>