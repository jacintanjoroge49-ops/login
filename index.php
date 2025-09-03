<?php
session_start();

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'auth');
define('DB_USER', 'root');
define('DB_PASS', ''); // Change this to your MySQL password

// Database Connection
function getDBConnection() {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8", DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch(PDOException $e) {
        die("Connection failed: " . $e->getMessage());
    }
}

// Initialize database and create table if it doesn't exist
function initializeDatabase() {
    try {
        $pdo = getDBConnection();
        $sql = "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $pdo->exec($sql);
        return true;
    } catch(PDOException $e) {
        return false;
    }
}

// Initialize the database
initializeDatabase();

// Helper functions
function userExists($email) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->rowCount() > 0;
    } catch(PDOException $e) {
        return false;
    }
}

function createUser($email, $password, $name) {
    if (userExists($email)) {
        return false;
    }
    
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        return $stmt->execute([$name, $email, $hashedPassword]);
    } catch(PDOException $e) {
        // For debugging only. In production, use error_log instead of die.
        die("Create user error: " . $e->getMessage());
    }
}

function verifyUser($email, $password) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT password FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return false;
        }
        
        return password_verify($password, $user['password']);
    } catch(PDOException $e) {
        return false;
    }
}

function getUserName($email) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        return $user['name'] ?? '';
    } catch(PDOException $e) {
        return '';
    }
}

function getUserData($email) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, name, email, created_at FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        return null;
    }
}

function getAllUsers() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, name, email, created_at FROM users ORDER BY created_at DESC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        return [];
    }
}

// Handle form submissions
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'signup':
                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $confirmPassword = $_POST['confirm_password'] ?? '';
                
                if (empty($name) || empty($email) || empty($password)) {
                    $message = 'All fields are required.';
                    $messageType = 'error';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $message = 'Please enter a valid email address.';
                    $messageType = 'error';
                } elseif (strlen($password) < 6) {
                    $message = 'Password must be at least 6 characters long.';
                    $messageType = 'error';
                } elseif ($password !== $confirmPassword) {
                    $message = 'Passwords do not match.';
                    $messageType = 'error';
                } elseif (userExists($email)) {
                    $message = 'An account with this email already exists.';
                    $messageType = 'error';
                } else {
                    if (createUser($email, $password, $name)) {
                        $message = 'Account created successfully! You can now log in.';
                        $messageType = 'success';
                    } else {
                        $message = 'Failed to create account. Please try again.';
                        $messageType = 'error';
                    }
                }
                break;
                
            case 'login':
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                
                if (empty($email) || empty($password)) {
                    $message = 'Please enter both email and password.';
                    $messageType = 'error';
                } elseif (verifyUser($email, $password)) {
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_name'] = getUserName($email);
                    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=dashboard');
                    exit;
                } else {
                    $message = 'Invalid email or password.';
                    $messageType = 'error';
                }
                break;
                
            case 'logout':
                session_destroy();
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit;
        }
    }
}

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_email']);
$currentPage = $_GET['page'] ?? 'login';

// Redirect to login if not authenticated and trying to access dashboard
if (!$isLoggedIn && $currentPage === 'dashboard') {
    $currentPage = 'login';
}

// Get user data for dashboard
$userData = null;
if ($isLoggedIn) {
    $userData = getUserData($_SESSION['user_email']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PHP MySQL Authentication System</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .container {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 400px;
        }
        .dashboard-container { max-width: 800px; text-align: center; }
        h1, h2 { text-align: center; margin-bottom: 1.5rem; color: #333; }
        .form-group { margin-bottom: 1rem; }
        label { display: block; margin-bottom: 0.5rem; color: #555; font-weight: 500; }
        input[type="text"], input[type="email"], input[type="password"] {
            width: 100%; padding: 0.75rem; border: 2px solid #e1e5e9;
            border-radius: 5px; font-size: 1rem; transition: border-color 0.3s;
        }
        input[type="text"]:focus, input[type="email"]:focus, input[type="password"]:focus {
            outline: none; border-color: #667eea;
        }
        .btn {
            width: 100%; padding: 0.75rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white; border: none; border-radius: 5px;
            font-size: 1rem; cursor: pointer; transition: transform 0.2s;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn-secondary { background: #6c757d; margin-top: 1rem; }
        .message {
            padding: 0.75rem; margin-bottom: 1rem;
            border-radius: 5px; text-align: center;
        }
        .message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .toggle-form { text-align: center; margin-top: 1rem; }
        .toggle-form a { color: #667eea; text-decoration: none; }
        .toggle-form a:hover { text-decoration: underline; }
        .user-info {
            background: #f8f9fa; padding: 1rem; border-radius: 5px;
            margin-bottom: 1rem; text-align: left;
        }
        .user-info h3 { color: #333; margin-bottom: 0.5rem; }
        .user-info p { color: #666; margin-bottom: 0.5rem; }
        .db-info {
            background: #e7f3ff; border: 1px solid #b3d9ff;
            border-radius: 5px; padding: 1rem; margin-bottom: 1rem;
        }
        .db-info h4 { color: #0066cc; margin-bottom: 0.5rem; }
        .db-info p { color: #004499; font-size: 0.9rem; margin-bottom: 0.3rem; }
    </style>
</head>
<body>
    <div class="container <?php echo $isLoggedIn && $currentPage === 'dashboard' ? 'dashboard-container' : ''; ?>">
        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($isLoggedIn && $currentPage === 'dashboard'): ?>
            <!-- Dashboard -->
            <h1>Welcome to Your Dashboard</h1>
            
            <div class="db-info">
                <h4>🗄 Database Information</h4>
                <p><strong>Database:</strong> auth</p>
                <p><strong>Host:</strong> localhost</p>
                <p><strong>Table:</strong> users</p>
                <p>✅ Data is now stored in MySQL database</p>
                <p>🔗 You can view this data in phpMyAdmin</p>
            </div>
            
            <?php if ($userData): ?>
            <div class="user-info">
                <h3>Your Account Details</h3>
                <p><strong>User ID:</strong> <?php echo htmlspecialchars($userData['id']); ?></p>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($userData['name']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($userData['email']); ?></p>
                <p><strong>Member Since:</strong> <?php echo date('F j, Y g:i A', strtotime($userData['created_at'])); ?></p>
                <p><strong>Status:</strong> ✅ Logged In</p>
            </div>
            <?php endif; ?>
            
            <p>You have successfully logged into the system. This data is now stored in MySQL database and can be viewed in phpMyAdmin.</p>
            
            <form method="POST">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-secondary">Logout</button>
            </form>
            
        <?php elseif ($currentPage === 'signup'): ?>
            <!-- Sign Up Form -->
            <h2>Create Account</h2>
            <form method="POST">
                <input type="hidden" name="action" value="signup">
                
                <div class="form-group">
                    <label for="name">Full Name:</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address:</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password:</label>
                    <input type="password" id="password" name="password" minlength="6" required>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password:</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="6" required>
                </div>
                
                <button type="submit" class="btn">Create Account</button>
            </form>
            
            <div class="toggle-form">
                <p>Already have an account? <a href="?page=login">Login here</a></p>
            </div>
            
        <?php else: ?>
            <!-- Login Form -->
            <h2>Login</h2>
            <form method="POST">
                <input type="hidden" name="action" value="login">
                
                <div class="form-group">
                    <label for="email">Email Address:</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password:</label>
                    <input type="password" id="password" name="password" required>
                </div>
                
                <button type="submit" class="btn">Login</button>
            </form>
            
            <div class="toggle-form">
                <p>Don't have an account? <a href="?page=signup">Sign up here</a></p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>