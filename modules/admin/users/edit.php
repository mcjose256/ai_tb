<?php
/**
 * Edit User
 * Super Admin can change roles and update user info
 */

$pageTitle = "Edit User";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require admin access
requireLogin();
requireAdmin();

$user_id = intval(get('id'));
if ($user_id <= 0) {
    redirect('list.php');
    exit;
}

// Initialize variables
$error = '';
$success = '';

// Fetch user details
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "User not found.";
    redirect('list.php');
    exit;
}

$user = $result->fetch_assoc();
$stmt->close();

// Process form submission
if (isPost()) {
    $email = sanitize(post('email'));
    $full_name = sanitize(post('full_name'));
    $role = post('role');
    $phone_number = sanitize(post('phone_number'));
    $department = sanitize(post('department'));
    $license_number = sanitize(post('license_number'));
    $status = post('status');
    $new_password = post('new_password');
    
    // Validate inputs
    if (empty($email)) {
        $error = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } elseif (empty($full_name)) {
        $error = 'Full name is required';
    } elseif (empty($role)) {
        $error = 'Role is required';
    } else {
        // Check if email exists for another user
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $check_stmt->bind_param("si", $email, $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $error = 'Email already exists for another user';
        } else {
            // Update user
            if (!empty($new_password)) {
                // Update with new password
                $password_hash = $new_password; // In production: password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $conn->prepare("UPDATE users SET email = ?, full_name = ?, role = ?, phone_number = ?, department = ?, license_number = ?, status = ?, password_hash = ? WHERE user_id = ?");
                $update_stmt->bind_param("ssssssssi", $email, $full_name, $role, $phone_number, $department, $license_number, $status, $password_hash, $user_id);
            } else {
                // Update without changing password
                $update_stmt = $conn->prepare("UPDATE users SET email = ?, full_name = ?, role = ?, phone_number = ?, department = ?, license_number = ?, status = ? WHERE user_id = ?");
                $update_stmt->bind_param("sssssssi", $email, $full_name, $role, $phone_number, $department, $license_number, $status, $user_id);
            }
            
            if ($update_stmt->execute()) {
                // Log activity
                logActivity($conn, 'update_user', 'users', $user_id, "Updated user: {$user['username']} - Role changed to: $role", null);
                
                $_SESSION['success_message'] = "User '{$user['username']}' updated successfully.";
                redirect('list.php');
                exit;
            } else {
                $error = 'Error updating user: ' . $conn->error;
            }
            
            $update_stmt->close();
        }
        
        $check_stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user-edit"></i> Edit User</h1>
    <p>Update user information and change role</p>
</div>

<?php if (!empty($error)): ?>
    <?php echo showError($error); ?>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" action="">
            <!-- Account Information -->
            <div class="form-section">
                <h3>Account Information</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                        <span class="help-text">Username cannot be changed</span>
                    </div>
                    
                    <div class="form-group">
                        <label>Email <span class="required">*</span></label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars(isPost() ? post('email') : $user['email']); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" class="form-control" minlength="6">
                        <span class="help-text">Leave blank to keep current password</span>
                    </div>
                    
                    <div class="form-group">
                        <label>Account Created</label>
                        <input type="text" class="form-control" value="<?php echo date('M d, Y', strtotime($user['created_at'])); ?>" disabled>
                    </div>
                </div>
            </div>
            
            <!-- Personal Information -->
            <div class="form-section">
                <h3>Personal Information</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Full Name <span class="required">*</span></label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars(isPost() ? post('full_name') : $user['full_name']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone_number" class="form-control" value="<?php echo htmlspecialchars(isPost() ? post('phone_number') : $user['phone_number']); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Department</label>
                        <input type="text" name="department" class="form-control" value="<?php echo htmlspecialchars(isPost() ? post('department') : $user['department']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>License Number</label>
                        <input type="text" name="license_number" class="form-control" value="<?php echo htmlspecialchars(isPost() ? post('license_number') : $user['license_number']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Role and Status -->
            <div class="form-section">
                <h3>Role & Permissions</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>User Role <span class="required">*</span></label>
                        <select name="role" class="form-control" required>
                            <?php 
                            $current_role = isPost() ? post('role') : $user['role'];
                            foreach (getAllRoles() as $role_code => $role_name): 
                            ?>
                            <option value="<?php echo $role_code; ?>" <?php echo $current_role === $role_code ? 'selected' : ''; ?>>
                                <?php echo $role_name; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="help-text">Current: <?php echo displayRoleBadge($user['role']); ?></span>
                    </div>
                    
                    <div class="form-group">
                        <label>Account Status <span class="required">*</span></label>
                        <select name="status" class="form-control" required>
                            <?php 
                            $current_status = isPost() ? post('status') : $user['status'];
                            ?>
                            <option value="active" <?php echo $current_status === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $current_status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="suspended" <?php echo $current_status === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Update User
                </button>
                <a href="list.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>