<?php
require_once 'config/database.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$errors = [];
$form_data = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_data['name'] = trim($_POST['name']);
    $form_data['email'] = trim($_POST['email']);
    $form_data['username'] = trim($_POST['username'] ?? '');
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    $terms = isset($_POST['terms']);

    // Validation
    if (empty($form_data['name'])) {
        $errors['name'] = 'Full name is required.';
    } elseif (strlen($form_data['name']) < 2) {
        $errors['name'] = 'Name must be at least 2 characters.';
    }

    if (empty($form_data['email'])) {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Invalid email format.';
    } else {
        // Check if email exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$form_data['email']]);
        if ($stmt->fetch()) {
            $errors['email'] = 'Email already registered.';
        }
    }

    // Generate username if not provided (use email prefix or name)
    if (empty($form_data['username'])) {
        $form_data['username'] = strtolower(explode('@', $form_data['email'])[0]);
        // Ensure uniqueness
        $base = $form_data['username'];
        $i = 1;
        while (true) {
            $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$form_data['username']]);
            if (!$stmt->fetch()) break;
            $form_data['username'] = $base . $i;
            $i++;
        }
    } else {
        // Check if username exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$form_data['username']]);
        if ($stmt->fetch()) {
            $errors['username'] = 'Username already taken.';
        }
    }

    if (empty($password)) {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    } elseif (!preg_match('/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d@$!%*#?&]{6,}$/', $password)) {
        $errors['password'] = 'Password must contain at least one letter and one number.';
    }

    if ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }

    if (!$terms) {
        $errors['terms'] = 'You must agree to the terms.';
    }

    if (empty($errors)) {
        // Hash password
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        // Insert user (role default 'staff')
        $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, role) VALUES (?, ?, ?, ?, 'staff')");
        if ($stmt->execute([$form_data['username'], $form_data['email'], $hashed, $form_data['name']])) {
            // Auto-login after registration
            $_SESSION['user_id'] = $db->lastInsertId();
            $_SESSION['username'] = $form_data['username'];
            $_SESSION['role'] = 'staff';

            header('Location: index.php');
            exit();
        } else {
            $errors['general'] = 'Registration failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Inventory System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Same base styles as login, with additions for register */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 500px;
            margin: 0 auto;
        }

        .logo {
            text-align: center;
            margin-bottom: 40px;
        }

        .logo a {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: white;
            font-size: 2rem;
            font-weight: 700;
        }

        .logo i {
            font-size: 2.5rem;
        }

        .form-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 50px 40px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
            position: relative;
            overflow: hidden;
        }

        .form-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, #764ba2, #667eea);
        }

        .form-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .form-header h1 {
            font-size: 2.2rem;
            color: #333;
            margin-bottom: 10px;
        }

        .form-header p {
            color: #666;
            font-size: 1.1rem;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
        }

        .input-with-icon {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 15px 15px 15px 45px;
            border: 2px solid #e1e1e1;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f9f9f9;
        }

        .form-input:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.1);
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #888;
            font-size: 1.2rem;
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #888;
            cursor: pointer;
        }

        .password-strength {
            margin-top: 8px;
            font-size: 0.85rem;
        }

        .strength-bar {
            height: 5px;
            background: #e1e1e1;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: all 0.3s ease;
        }

        .strength-weak { background: #ff4757; width: 33%; }
        .strength-medium { background: #ffa502; width: 66%; }
        .strength-strong { background: #2ed573; width: 100%; }

        .terms {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 25px;
        }

        .terms input {
            margin-top: 5px;
            width: 18px;
            height: 18px;
        }

        .terms a {
            color: #667eea;
            text-decoration: none;
        }

        .submit-btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(90deg, #764ba2, #667eea);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 25px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .divider {
            text-align: center;
            position: relative;
            margin: 25px 0;
            color: #888;
        }
        .divider::before, .divider::after {
            content: '';
            position: absolute;
            top: 50%;
            width: 45%;
            height: 1px;
            background: #e1e1e1;
        }
        .divider::before { left: 0; }
        .divider::after { right: 0; }

        .social-login {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .social-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.3rem;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .social-btn:hover { transform: translateY(-5px); }
        .facebook { background: #3b5998; }
        .google { background: #dd4b39; }
        .twitter { background: #1da1f2; }

        .toggle-form {
            text-align: center;
            color: #666;
            margin-top: 25px;
        }

        .toggle-link {
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
        }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .alert-danger {
            background: #ff4757;
            color: white;
        }
        .alert-success {
            background: #2ed573;
            color: white;
        }

        .error-message {
            color: #ff4757;
            font-size: 0.85rem;
            margin-top: 5px;
            display: block;
        }

        .back-home {
            text-align: center;
            margin-top: 20px;
        }
        .back-home a {
            color: white;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        @media (max-width: 576px) {
            .form-container { padding: 40px 25px; }
            .form-header h1 { font-size: 1.8rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <a href="index.php">
                <i class="fas fa-cubes"></i>
                <span>InventorySystem</span>
            </a>
        </div>

        <div class="form-container">
            <div class="form-header">
                <h1>Create Account</h1>
                <p>Sign up to manage your inventory</p>
            </div>

            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-danger"><?php echo $errors['general']; ?></div>
            <?php endif; ?>

            <form method="POST" id="register-form">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <div class="input-with-icon">
                        <input type="text" id="name" name="name" class="form-input <?php echo isset($errors['name']) ? 'error' : ''; ?>" 
                               placeholder="Enter your full name" value="<?php echo htmlspecialchars($form_data['name'] ?? ''); ?>" required>
                        <i class="fas fa-user input-icon"></i>
                    </div>
                    <?php if (isset($errors['name'])): ?>
                        <span class="error-message"><?php echo $errors['name']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <div class="input-with-icon">
                        <input type="email" id="email" name="email" class="form-input <?php echo isset($errors['email']) ? 'error' : ''; ?>" 
                               placeholder="Enter your email" value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>" required>
                        <i class="fas fa-envelope input-icon"></i>
                    </div>
                    <?php if (isset($errors['email'])): ?>
                        <span class="error-message"><?php echo $errors['email']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="username">Username (optional)</label>
                    <div class="input-with-icon">
                        <input type="text" id="username" name="username" class="form-input <?php echo isset($errors['username']) ? 'error' : ''; ?>" 
                               placeholder="Choose a username" value="<?php echo htmlspecialchars($form_data['username'] ?? ''); ?>">
                        <i class="fas fa-at input-icon"></i>
                    </div>
                    <?php if (isset($errors['username'])): ?>
                        <span class="error-message"><?php echo $errors['username']; ?></span>
                    <?php endif; ?>
                    <small class="text-muted">If left blank, we'll generate one for you.</small>
                </div>

                <div class="form-group">
                    <label for="password">Password *</label>
                    <div class="input-with-icon">
                        <input type="password" id="password" name="password" class="form-input <?php echo isset($errors['password']) ? 'error' : ''; ?>" 
                               placeholder="Create a password" required>
                        <i class="fas fa-lock input-icon"></i>
                        <span class="password-toggle" id="password-toggle">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="password-strength-bar"></div>
                        </div>
                        <span class="strength-text" id="password-strength-text">Password strength: Very weak</span>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <span class="error-message"><?php echo $errors['password']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <div class="input-with-icon">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input <?php echo isset($errors['confirm']) ? 'error' : ''; ?>" 
                               placeholder="Confirm your password" required>
                        <i class="fas fa-lock input-icon"></i>
                        <span class="password-toggle" id="confirm-toggle">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <?php if (isset($errors['confirm'])): ?>
                        <span class="error-message"><?php echo $errors['confirm']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="terms">
                    <input type="checkbox" id="terms" name="terms" <?php echo isset($_POST['terms']) ? 'checked' : ''; ?> required>
                    <label for="terms">I agree to the <a href="#" class="terms-link">Terms of Service</a> and <a href="#" class="terms-link">Privacy Policy</a></label>
                </div>
                <?php if (isset($errors['terms'])): ?>
                    <span class="error-message"><?php echo $errors['terms']; ?></span>
                <?php endif; ?>

                <button type="submit" class="submit-btn">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>
            </form>

            <div class="divider">Or sign up with</div>

            <div class="social-login">
                <button class="social-btn facebook"><i class="fab fa-facebook-f"></i></button>
                <button class="social-btn google"><i class="fab fa-google"></i></button>
                <button class="social-btn twitter"><i class="fab fa-twitter"></i></button>
            </div>

            <div class="toggle-form">
                Already have an account?
                <a href="login.php" class="toggle-link">Sign In</a>
            </div>
        </div>

        <div class="back-home">
            <a href="index.php">
                <i class="fas fa-arrow-left"></i> Back to Home
            </a>
        </div>
    </div>

    <script>
        // Password toggles
        function setupPasswordToggle(toggleId, inputId) {
            const toggle = document.getElementById(toggleId);
            const input = document.getElementById(inputId);
            toggle.addEventListener('click', () => {
                const type = input.type === 'password' ? 'text' : 'password';
                input.type = type;
                toggle.querySelector('i').classList.toggle('fa-eye');
                toggle.querySelector('i').classList.toggle('fa-eye-slash');
            });
        }
        setupPasswordToggle('password-toggle', 'password');
        setupPasswordToggle('confirm-toggle', 'confirm_password');

        // Password strength meter
        const passwordInput = document.getElementById('password');
        const strengthBar = document.getElementById('password-strength-bar');
        const strengthText = document.getElementById('password-strength-text');

        function checkStrength(password) {
            let strength = 0;
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;

            strengthBar.className = 'strength-fill';
            if (strength <= 2) {
                strengthBar.classList.add('strength-weak');
                strengthText.textContent = 'Weak';
            } else if (strength <= 4) {
                strengthBar.classList.add('strength-medium');
                strengthText.textContent = 'Medium';
            } else {
                strengthBar.classList.add('strength-strong');
                strengthText.textContent = 'Strong';
            }
        }

        passwordInput.addEventListener('input', () => checkStrength(passwordInput.value));

        // Social buttons demo
        document.querySelectorAll('.social-btn').forEach(btn => {
            btn.addEventListener('click', () => alert('Social login demo. Not implemented.'));
        });

        // Terms links demo
        document.querySelectorAll('.terms-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                alert('Terms and conditions would be shown here.');
            });
        });
    </script>
</body>
</html>