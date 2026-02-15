<?php
$pageTitle = "Suppliers";
require_once 'includes/header.php';
require_once 'config/database.php';

// Fallback flash message functions (if missing from config)
if (!function_exists('setFlash')) {
    function setFlash($type, $message) {
        $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
    }
}
if (!function_exists('displayFlashMessages')) {
    function displayFlashMessages() {
        if (empty($_SESSION['flash_messages'])) return '';
        $output = '';
        foreach ($_SESSION['flash_messages'] as $msg) {
            $output .= '<div class="alert alert-' . $msg['type'] . ' alert-dismissible fade show">' . htmlspecialchars($msg['message']) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
        unset($_SESSION['flash_messages']);
        return $output;
    }
}

if (!hasPermission('manager')) {
    setFlash('danger', 'You do not have permission to manage suppliers.');
    header('Location: index.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle delete request
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = $_GET['delete'];
    $checkStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE supplier_id = ?");
    $checkStmt->execute([$id]);
    $count = $checkStmt->fetchColumn();
    if ($count > 0) {
        setFlash('danger', 'Cannot delete supplier because they have associated products.');
    } else {
        $deleteStmt = $db->prepare("DELETE FROM suppliers WHERE id = ?");
        if ($deleteStmt->execute([$id])) {
            setFlash('success', 'Supplier deleted successfully.');
        } else {
            setFlash('danger', 'Error deleting supplier.');
        }
    }
    header('Location: suppliers.php');
    exit();
}

// Handle add/edit form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $name = trim($_POST['name']);
    $contact_person = trim($_POST['contact_person']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    $errors = [];
    if (empty($name)) $errors[] = 'Supplier name is required.';
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';

    if (empty($errors)) {
        if ($action === 'add') {
            $stmt = $db->prepare("INSERT INTO suppliers (name, contact_person, email, phone, address) VALUES (?, ?, ?, ?, ?)");
            if ($stmt->execute([$name, $contact_person, $email, $phone, $address])) {
                setFlash('success', 'Supplier added successfully.');
            } else {
                setFlash('danger', 'Error adding supplier.');
            }
        } elseif ($action === 'edit' && isset($_POST['id']) && is_numeric($_POST['id'])) {
            $id = $_POST['id'];
            $stmt = $db->prepare("UPDATE suppliers SET name=?, contact_person=?, email=?, phone=?, address=? WHERE id=?");
            if ($stmt->execute([$name, $contact_person, $email, $phone, $address, $id])) {
                setFlash('success', 'Supplier updated successfully.');
            } else {
                setFlash('danger', 'Error updating supplier.');
            }
        }
    } else {
        foreach ($errors as $error) setFlash('danger', $error);
    }
    header('Location: suppliers.php');
    exit();
}

// Fetch all suppliers with error handling
try {
    // Use full table names to avoid alias parsing issues
    $stmt = $db->query("
        SELECT suppliers.*, 
               (SELECT COUNT(*) FROM products WHERE products.supplier_id = suppliers.id) as product_count 
        FROM suppliers 
        ORDER BY name
    ");
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    if ($e->getCode() == '42S02') { // Table not found
        setFlash('danger', 'The suppliers table does not exist. Please run the database installation script.');
        $suppliers = [];
    } else {
        setFlash('danger', 'Database error: ' . $e->getMessage());
        $suppliers = [];
    }
}
?>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0">Manage Suppliers</h4>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#supplierModal" onclick="clearForm()">
                    <i class="bi bi-plus-circle"></i> Add New Supplier
                </button>
            </div>
            <div class="card-body">
                <?php echo displayFlashMessages(); ?>

                <?php if (empty($suppliers)): ?>
                    <div class="alert alert-info">No suppliers found. Create your first supplier.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" id="suppliersTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Contact Person</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Products</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($suppliers as $supplier): ?>
                            <tr>
                                <td><?php echo $supplier['id']; ?></td>
                                <td><?php echo htmlspecialchars($supplier['name']); ?></td>
                                <td><?php echo htmlspecialchars($supplier['contact_person']); ?></td>
                                <td><?php echo htmlspecialchars($supplier['email']); ?></td>
                                <td><?php echo htmlspecialchars($supplier['phone']); ?></td>
                                <td><?php echo $supplier['product_count']; ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" onclick="editSupplier(<?php echo htmlspecialchars(json_encode($supplier)); ?>)">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                    <a href="?delete=<?php echo $supplier['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this supplier?')">
                                        <i class="bi bi-trash"></i> Delete
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="supplierId">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Add New Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">Supplier Name *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="contact_person" class="form-label">Contact Person</label>
                        <input type="text" class="form-control" id="contact_person" name="contact_person">
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email">
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function clearForm() {
    document.getElementById('action').value = 'add';
    document.getElementById('supplierId').value = '';
    document.getElementById('modalTitle').innerText = 'Add New Supplier';
    document.getElementById('name').value = '';
    document.getElementById('contact_person').value = '';
    document.getElementById('email').value = '';
    document.getElementById('phone').value = '';
    document.getElementById('address').value = '';
}

function editSupplier(supplier) {
    document.getElementById('action').value = 'edit';
    document.getElementById('supplierId').value = supplier.id;
    document.getElementById('modalTitle').innerText = 'Edit Supplier';
    document.getElementById('name').value = supplier.name;
    document.getElementById('contact_person').value = supplier.contact_person || '';
    document.getElementById('email').value = supplier.email || '';
    document.getElementById('phone').value = supplier.phone || '';
    document.getElementById('address').value = supplier.address || '';

    var modal = new bootstrap.Modal(document.getElementById('supplierModal'));
    modal.show();
}

$(document).ready(function() {
    $('#suppliersTable').DataTable();
});
</script>

<?php require_once 'includes/footer.php'; ?>