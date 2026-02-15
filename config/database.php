<?php
session_start();

class Database {
    private $host = "localhost";
    private $db_name = "inventory_system";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }
        return $this->conn;
    }
}

// Authentication check
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}

function hasPermission($requiredRole) {
    if (!isset($_SESSION['role'])) {
        return false;
    }
    
    $roleHierarchy = ['staff' => 1, 'manager' => 2, 'admin' => 3];
    return $roleHierarchy[$_SESSION['role']] >= $roleHierarchy[$requiredRole];
}
// Flash message functions
function setFlash($type, $message) {
    $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
}

function getFlashMessages() {
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

function displayFlashMessages() {
    $messages = getFlashMessages();
    $output = '';
    foreach ($messages as $msg) {
        $output .= '<div class="alert alert-' . $msg['type'] . ' alert-dismissible fade show">' . htmlspecialchars($msg['message']) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    return $output;
}
?>