<?php
session_start();
require_once __DIR__ . '/db.php';

// Helper functions
function generateSessionToken() {
    return bin2hex(random_bytes(32));
}

function setUserSession($userId, $email, $role) {
    $token = generateSessionToken();
    $expires = date('Y-m-d H:i:s', strtotime('+7 days'));
    
    $stmt = $mysqli->prepare('INSERT INTO sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $userId, $token, $expires);
    $stmt->execute();
    $stmt->close();
    
    $_SESSION['user_id'] = $userId;
    $_SESSION['email'] = $email;
    $_SESSION['role'] = $role;
    $_SESSION['session_token'] = $token;
    
    setcookie('session_token', $token, time() + (7 * 24 * 60 * 60), '/', '', false, true);
}

function checkAuth() {
    global $mysqli;
    
    if (isset($_SESSION['user_id'])) {
        // Verify session token
        if (isset($_SESSION['session_token'])) {
            $stmt = $mysqli->prepare('SELECT user_id, expires_at FROM sessions WHERE session_token = ? AND expires_at > NOW()');
            $stmt->bind_param('s', $_SESSION['session_token']);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                return true;
            }
        }
    }
    
    // Check cookie
    if (isset($_COOKIE['session_token'])) {
        $stmt = $mysqli->prepare('SELECT u.id, u.email, u.role FROM sessions s JOIN users u ON s.user_id = u.id WHERE s.session_token = ? AND s.expires_at > NOW()');
        $stmt->bind_param('s', $_COOKIE['session_token']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['email'] = $row['email'];
            $_SESSION['role'] = $row['role'];
            $_SESSION['session_token'] = $_COOKIE['session_token'];
            return true;
        }
    }
    
    return false;
}

function requireAuth() {
    if (!checkAuth()) {
        header('Location: login.html?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

function requireRole($requiredRole) {
    requireAuth();
    if ($_SESSION['role'] !== $requiredRole && $_SESSION['role'] !== 'admin') {
        header('Location: index.html');
        exit;
    }
}

function logout() {
    global $mysqli;
    
    if (isset($_SESSION['session_token'])) {
        $stmt = $mysqli->prepare('DELETE FROM sessions WHERE session_token = ?');
        $stmt->bind_param('s', $_SESSION['session_token']);
        $stmt->execute();
        $stmt->close();
    }
    
    session_destroy();
    setcookie('session_token', '', time() - 3600, '/');
}

// Return JSON for API calls
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'check_auth') {
    header('Content-Type: application/json');
    if (checkAuth()) {
        $stmt = $mysqli->prepare('SELECT id, email, full_name, role FROM users WHERE id = ?');
        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        echo json_encode(['authenticated' => true, 'user' => $user]);
    } else {
        echo json_encode(['authenticated' => false]);
    }
    exit;
}

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    header('Content-Type: application/json');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if ($email === '' || $password === '') {
        echo json_encode(['success' => false, 'message' => 'Email and password are required']);
        exit;
    }
    
    $stmt = $mysqli->prepare('SELECT id, email, password_hash, full_name, role FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        if (password_verify($password, $row['password_hash'])) {
            setUserSession($row['id'], $row['email'], $row['role']);
            
            // Redirect to dashboard or requested page (health questionnaire only after signup)
            $redirect = $_POST['redirect'] ?? 'dashboard.html';
            echo json_encode(['success' => true, 'redirect' => $redirect]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
    }
    $stmt->close();
    exit;
}

// Handle signup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'signup') {
    header('Content-Type: application/json');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? null;
    
    if ($email === '' || $password === '' || $full_name === '') {
        echo json_encode(['success' => false, 'message' => 'Full name, email, and password are required']);
        exit;
    }
    
    if (strlen($password) < 8) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters']);
        exit;
    }
    
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $mysqli->prepare('INSERT INTO users (email, password_hash, full_name, phone, date_of_birth) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $email, $password_hash, $full_name, $phone, $date_of_birth);
    
    if ($stmt->execute()) {
        $userId = $mysqli->insert_id;
        setUserSession($userId, $email, 'patient');
        // Always redirect to health questionnaire after signup
        echo json_encode(['success' => true, 'redirect' => 'health-questionnaire.html']);
    } else {
        if ($mysqli->errno === 1062) {
            echo json_encode(['success' => false, 'message' => 'Email already registered']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
        }
    }
    $stmt->close();
    exit;
}

// Handle logout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    header('Content-Type: application/json');
    logout();
    echo json_encode(['success' => true, 'redirect' => 'index.html']);
    exit;
}
?>
