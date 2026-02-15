<?php
$pageTitle = "Categories";
require_once 'includes/header.php';
require_once 'config/database.php';

// Fallback flash message functions (in case they're missing from config)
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

if (!hasPermission('staff')) {
    setFlash('danger', 'You do not have permission to manage categories.');
    header('Location: index.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle delete request
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = $_GET['delete'];
    $checkStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
    $checkStmt->execute([$id]);
    $count = $checkStmt->fetchColumn();
    if ($count > 0) {
        setFlash('danger', 'Cannot delete category because it has associated products.');
    } else {
        $deleteStmt = $db->prepare("DELETE FROM categories WHERE id = ?");
        if ($deleteStmt->execute([$id])) {
            setFlash('success', 'Category deleted successfully.');
        } else {
            setFlash('danger', 'Error deleting category.');
        }
    }
    header('Location: categories.php');
    exit();
}

// Handle add/edit form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);

    $errors = [];
    if (empty($name)) $errors[] = 'Category name is required.';

    if (empty($errors)) {
        if ($action === 'add') {
            $stmt = $db->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
            if ($stmt->execute([$name, $description])) {
                setFlash('success', 'Category added successfully.');
            } else {
                setFlash('danger', 'Error adding category.');
            }
        } elseif ($action === 'edit' && isset($_POST['id']) && is_numeric($_POST['id'])) {
            $id = $_POST['id'];
            $stmt = $db->prepare("UPDATE categories SET name=?, description=? WHERE id=?");
            if ($stmt->execute([$name, $description, $id])) {
                setFlash('success', 'Category updated successfully.');
            } else {
                setFlash('danger', 'Error updating category.');
            }
        }
    } else {
        foreach ($errors as $error) setFlash('danger', $error);
    }
    header('Location: categories.php');
    exit();
}

// Fetch all categories
try {
    $stmt = $db->query("
        SELECT categories.*, 
               (SELECT COUNT(*) FROM products WHERE products.category_id = categories.id) as product_count 
        FROM categories 
        ORDER BY name
    ");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    setFlash('danger', 'Database error: ' . $e->getMessage());
    $categories = [];
}
?>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0">Manage Categories</h4>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="clearForm()">
                    <i class="bi bi-plus-circle"></i> Add New Category
                </button>
            </div>
            <div class="card-body">
                <?php echo displayFlashMessages(); ?>

                <?php if (empty($categories)): ?>
                    <div class="alert alert-info">No categories found. Create your first category.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" id="categoriesTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Products</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td><?php echo $cat['id']; ?></td>
                                <td><?php echo htmlspecialchars($cat['name']); ?></td>
                                <td><?php echo htmlspecialchars($cat['description']); ?></td>
                                <td><?php echo $cat['product_count']; ?></td>
                                <td><?php echo date('Y-m-d', strtotime($cat['created_at'])); ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" onclick="editCategory(<?php echo htmlspecialchars(json_encode($cat)); ?>)">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                    <a href="?delete=<?php echo $cat['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this category?')">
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

<!-- Category Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="categoryId">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Add New Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">Category Name *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function clearForm() {
    document.getElementById('action').value = 'add';
    document.getElementById('categoryId').value = '';
    document.getElementById('modalTitle').innerText = 'Add New Category';
    document.getElementById('name').value = '';
    document.getElementById('description').value = '';
}

function editCategory(cat) {
    document.getElementById('action').value = 'edit';
    document.getElementById('categoryId').value = cat.id;
    document.getElementById('modalTitle').innerText = 'Edit Category';
    document.getElementById('name').value = cat.name;
    document.getElementById('description').value = cat.description || '';

    var modal = new bootstrap.Modal(document.getElementById('categoryModal'));
    modal.show();
}

$(document).ready(function() {
    $('#categoriesTable').DataTable();
});
</script>

<?php require_once 'includes/footer.php'; ?>