<?php
/**
 * Login Page
 * TB AI Validation Platform - Mbarara Regional Referral Hospital
 * User authentication for the platform
 */

// Set page title
$pageTitle = "Login - TB AI Platform";

// Include required files
require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    redirect('/AI_TB/modules/dashboard/index.php');
}

// Initialize variables
$error = '';
$success = '';

// Check for various status messages
if (isset($_GET['timeout']) && $_GET['timeout'] == 1) {
    $error = 'Your session has expired due to inactivity. Please login again.';
}

if (isset($_GET['logout']) && $_GET['logout'] == 1) {
    $success = 'You have been logged out successfully.';
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'account_inactive':
            $error = 'Your account has been deactivated. Please contact the administrator.';
            break;
        case 'user_not_found':
            $error = 'User account not found. Please contact the administrator.';
            break;
        default:
            $error = 'An error occurred. Please try again.';
    }
}

// Process login form submission
if (isPost()) {
    $username = sanitize(post('username'));
    $password = post('password'); // Don't sanitize password (allows special chars)
    
    // Validate inputs
    if (empty($username)) {
        $error = 'Please enter your username or email';
    } elseif (empty($password)) {
        $error = 'Please enter your password';
    } else {
        // Query database for user - FIXED: Using is_active instead of status
        $stmt = $conn->prepare("SELECT user_id, username, email, password_hash, first_name, last_name, role, is_active 
                                FROM users 
                                WHERE (username = ? OR email = ?) AND is_active = 1");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Combine first_name and last_name into full_name
            $fullName = trim($user['first_name'] . ' ' . $user['last_name']);
            
            // Verify password
            // Using password_verify for hashed passwords (secure method)
            if (password_verify($password, $user['password_hash'])) {
                // Password correct - create session
                setUserSession(
                    $user['user_id'],
                    $fullName,  // Using combined full name
                    $user['role'],
                    $user['email']
                );
                
                // Update last login time
                $updateStmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
                $updateStmt->bind_param("i", $user['user_id']);
                $updateStmt->execute();
                
                // Log the login
                logActivity($conn, 'login', 'user', $user['user_id']);
                
                // Redirect to intended page or dashboard
                $redirectTo = isset($_SESSION['redirect_after_login']) 
                    ? $_SESSION['redirect_after_login'] 
                    : '/AI_TB/modules/dashboard/index.php';
                
                unset($_SESSION['redirect_after_login']);
                redirect($redirectTo);
            } else {
                $error = 'Invalid password. Please try again.';
                
                // Optional: Log failed login attempt
                // logActivity($conn, 'failed_login', 'user', 0, null, ['username' => $username]);
            }
        } else {
            $error = 'User not found or account is inactive.';
        }
        
        $stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="form-container" style="max-width: 450px;">
        <div class="form-header">
            <div style="text-align: center; margin-bottom: 1.5rem;">
                <h1 style="color: #2d3748; font-size: 1.8rem; font-weight: 700; margin-bottom: 0.5rem;">
                    TB AI Validation Platform
                </h1>
                <p style="color: #718096; font-size: 0.9rem; margin: 0;">
                    Mbarara Regional Referral Hospital
                </p>
            </div>
            <h2 style="font-size: 1.5rem; margin-bottom: 0.5rem;">Login to Platform</h2>
            <p style="color: #718096; font-size: 0.9rem;">Enter your credentials to access the system</p>
        </div>
        
        <?php if (!empty($error)): ?>
            <?php echo showError($error); ?>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <?php echo showSuccess($success); ?>
        <?php endif; ?>
        
        <form method="POST" action="" data-validate>
            <div class="form-group">
                <label for="username">Username or Email <span class="required">*</span></label>
                <input 
                    type="text" 
                    id="username" 
                    name="username" 
                    class="form-control" 
                    placeholder="Enter your username or email"
                    value="<?php echo isset($username) ? htmlspecialchars($username) : ''; ?>"
                    required
                    autofocus
                >
            </div>
            
            <div class="form-group">
                <label for="password">Password <span class="required">*</span></label>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    class="form-control" 
                    placeholder="Enter your password"
                    required
                >
            </div>
            
            <div class="form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                <label class="form-check-label" for="remember">Remember me</label>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="margin-right: 8px; vertical-align: text-bottom;">
                        <path d="M8 1a2 2 0 0 1 2 2v4H6V3a2 2 0 0 1 2-2zm3 6V3a3 3 0 0 0-6 0v4a2 2 0 0 0-2 2v5a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/>
                    </svg>
                    Login to System
                </button>
            </div>
        </form>
        
        <div style="text-align: center; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #e2e8f0;">
            <p style="color: #718096; font-size: 0.9rem; margin-bottom: 0.5rem;">
                <strong>Need access?</strong> Contact your system administrator.
            </p>
            <p style="color: #a0aec0; font-size: 0.85rem; margin: 0;">
                Authorized personnel only
            </p>
        </div>
        
        <!-- Development Testing Info - REMOVE IN PRODUCTION -->
        <div style="margin-top: 1.5rem; padding: 1rem; background: #fff5f5; border-radius: 6px; border-left: 4px solid #fc8181;">
            <p style="font-size: 0.85rem; margin: 0; color: #742a2a;"><strong>⚠️ Development Mode - Test Credentials:</strong></p>
            <p style="font-size: 0.85rem; margin: 0.5rem 0 0 0; color: #742a2a;">
                <strong>Admin:</strong> Username: <code>admin</code> | Password: <code>password</code>
            </p>
        </div>
    </div>
</div>

<style>
/* Additional login page styling */
.form-container {
    background: white;
    padding: 2.5rem;
    border-radius: 12px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    margin: 3rem auto;
}

.form-header {
    margin-bottom: 2rem;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-check {
    margin-bottom: 1.5rem;
}

.form-check-input {
    margin-right: 0.5rem;
}

.form-check-label {
    color: #4a5568;
    font-size: 0.9rem;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border: none;
    padding: 0.75rem 1.5rem;
    font-weight: 600;
    font-size: 1rem;
    transition: all 0.3s ease;
    cursor: pointer;
    border-radius: 6px;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px -5px rgba(102, 126, 234, 0.4);
}

.btn-primary:active {
    transform: translateY(0);
}

code {
    background: #f7fafc;
    padding: 2px 6px;
    border-radius: 3px;
    font-size: 0.9em;
    color: #e53e3e;
}
</style>

<?php require_once '../../includes/footer.php'; ?>