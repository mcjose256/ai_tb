<?php
/**
 * View User Details
 * Super Admin only
 */

$pageTitle = "User Details";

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

// Get user activity count
$activity_query = "SELECT COUNT(*) as activity_count FROM audit_logs WHERE user_id = ?";
$activity_stmt = $conn->prepare($activity_query);
$activity_stmt->bind_param("i", $user_id);
$activity_stmt->execute();
$activity_result = $activity_stmt->get_result();
$activity_count = $activity_result->fetch_assoc()['activity_count'];
$activity_stmt->close();

require_once '../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-user"></i> User Details</h1>
    <p>View complete user information</p>
</div>

<div class="card">
    <div class="card-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2 style="margin: 0 0 0.5rem 0; font-size: 1.5rem;"><?php echo htmlspecialchars($user['full_name']); ?></h2>
                <p style="margin: 0; opacity: 0.9;">@<?php echo htmlspecialchars($user['username']); ?> • <?php echo htmlspecialchars($user['email']); ?></p>
            </div>
            <div style="text-align: right;">
                <?php echo displayRoleBadge($user['role']); ?>
                <div style="margin-top: 0.5rem;">
                    <?php
                    $status_colors = [
                        'active' => '#2ecc71',
                        'inactive' => '#95a5a6',
                        'suspended' => '#e74c3c'
                    ];
                    $status_color = $status_colors[$user['status']] ?? '#95a5a6';
                    ?>
                    <span style="display: inline-block; padding: 6px 16px; background: <?php echo $status_color; ?>; color: white; border-radius: 16px; font-size: 13px; font-weight: 600;">
                        <?php echo ucfirst($user['status']); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <div class="card-body">
        <!-- Personal Information -->
        <div class="info-section">
            <h3><i class="fas fa-id-card"></i> Personal Information</h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="info-label">Full Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['full_name']); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Email:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['email']); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Phone Number:</span>
                    <span class="info-value"><?php echo $user['phone_number'] ? htmlspecialchars($user['phone_number']) : 'N/A'; ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Department:</span>
                    <span class="info-value"><?php echo $user['department'] ? htmlspecialchars($user['department']) : 'N/A'; ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">License Number:</span>
                    <span class="info-value"><?php echo $user['license_number'] ? htmlspecialchars($user['license_number']) : 'N/A'; ?></span>
                </div>
            </div>
        </div>
        
        <!-- Account Information -->
        <div class="info-section">
            <h3><i class="fas fa-user-shield"></i> Account Information</h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="info-label">Username:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['username']); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Role:</span>
                    <span class="info-value"><?php echo getRoleName($user['role']); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Status:</span>
                    <span class="info-value"><?php echo ucfirst($user['status']); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Last Login:</span>
                    <span class="info-value">
                        <?php 
                        if ($user['last_login']) {
                            echo date('M d, Y \a\t H:i', strtotime($user['last_login']));
                        } else {
                            echo 'Never logged in';
                        }
                        ?>
                    </span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Account Created:</span>
                    <span class="info-value"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></span>
                </div>
                
                <div class="info-item">
                    <span class="info-label">Last Updated:</span>
                    <span class="info-value"><?php echo date('M d, Y \a\t H:i', strtotime($user['updated_at'])); ?></span>
                </div>
            </div>
        </div>
        
        <!-- Activity Statistics -->
        <div class="info-section">
            <h3><i class="fas fa-chart-line"></i> Activity Statistics</h3>
            <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem;">
                <div class="stat-card" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);">
                    <div class="stat-value"><?php echo number_format($activity_count); ?></div>
                    <div class="stat-label">Total Activities</div>
                </div>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="form-actions" style="margin-top: 2rem;">
            <a href="edit.php?id=<?php echo $user['user_id']; ?>" class="btn btn-primary">
                <i class="fas fa-edit"></i> Edit User
            </a>
            
            <?php if ($user['user_id'] != getCurrentUserId()): ?>
            <a href="delete.php?id=<?php echo $user['user_id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this user?')">
                <i class="fas fa-trash"></i> Delete User
            </a>
            <?php endif; ?>
            
            <a href="list.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>