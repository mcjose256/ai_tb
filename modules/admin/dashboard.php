<?php
/**
 * Super Admin Dashboard
 * TB AI Validation Platform - MRRH
 * 
 * Features:
 * - System-wide statistics
 * - User management overview
 * - Activity tracking (who did what)
 * - Labels pending approval
 * - Quick admin actions
 */

$pageTitle = "Super Admin Dashboard";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requireAdmin(); // Only admins can access

$user_id = getCurrentUserId();
$username = getCurrentUserName();

// ====================
// SYSTEM STATISTICS
// ====================

// User statistics by role
$user_stats = $conn->query("
    SELECT 
        role,
        COUNT(*) as count,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count,
        SUM(CASE WHEN last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7days
    FROM users
    GROUP BY role
")->fetch_all(MYSQLI_ASSOC);

$total_users = $conn->query("SELECT COUNT(*) as cnt FROM users")->fetch_assoc()['cnt'] ?? 0;
$active_users = $conn->query("SELECT COUNT(*) as cnt FROM users WHERE is_active = 1")->fetch_assoc()['cnt'] ?? 0;
$inactive_users = $total_users - $active_users;

// System-wide content statistics
$stats = [
    'total_patients' => $conn->query("SELECT COUNT(*) as cnt FROM patients")->fetch_assoc()['cnt'] ?? 0,
    'total_slides' => $conn->query("SELECT COUNT(*) as cnt FROM slides")->fetch_assoc()['cnt'] ?? 0,
    'total_images' => $conn->query("SELECT COUNT(*) as cnt FROM images")->fetch_assoc()['cnt'] ?? 0,
    'total_labels' => $conn->query("SELECT COUNT(*) as cnt FROM labels")->fetch_assoc()['cnt'] ?? 0,
    
    // Labels by status
    'labels_pending' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'pending'")->fetch_assoc()['cnt'] ?? 0,
    'labels_needs_review' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'needs_review'")->fetch_assoc()['cnt'] ?? 0,
    'labels_approved' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'approved'")->fetch_assoc()['cnt'] ?? 0,
    'labels_rejected' => $conn->query("SELECT COUNT(*) as cnt FROM labels WHERE verification_status = 'rejected'")->fetch_assoc()['cnt'] ?? 0,
    
    // Images by status
    'images_unlabeled' => $conn->query("
        SELECT COUNT(*) as cnt 
        FROM images i 
        LEFT JOIN labels l ON i.image_id = l.image_id 
        WHERE l.label_id IS NULL
    ")->fetch_assoc()['cnt'] ?? 0,
    
    // Pending adjudications
    'pending_adjudications' => $conn->query("SELECT COUNT(*) as cnt FROM adjudication_results WHERE final_result IS NULL")->fetch_assoc()['cnt'] ?? 0,
];

// Study progress
$study_target = 512;
$study_progress = min(100, ($stats['total_slides'] / $study_target) * 100);

// ====================
// RECENT ACTIVITY LOG
// ====================

$recent_activity = $conn->query("
    SELECT
        al.log_id,
        al.action,
        al.entity_type AS table_name,
        al.entity_id AS record_id,
        al.created_at,
        al.ip_address,
        u.username,
        u.first_name,
        u.last_name,
        u.role
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.user_id
    ORDER BY al.created_at DESC
    LIMIT 15
");

// ====================
// RECENT USER REGISTRATIONS
// ====================

$recent_users = $conn->query("
    SELECT 
        user_id,
        username,
        email,
        first_name,
        last_name,
        role,
        is_active,
        created_at,
        last_login
    FROM users
    ORDER BY created_at DESC
    LIMIT 10
");

// ====================
// LABELS NEEDING APPROVAL
// ====================

$labels_for_review = $conn->query("
    SELECT 
        l.label_id,
        l.label,
        l.grade,
        l.verification_status,
        l.labeled_at,
        i.filename,
        i.field_number,
        s.slide_code,
        p.patient_number,
        u.username as labeled_by_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    JOIN users u ON l.labeled_by = u.user_id
    WHERE l.verification_status IN ('pending', 'needs_review')
    ORDER BY l.labeled_at DESC
    LIMIT 10
");

// ====================
// TOP CONTRIBUTORS (Most Active Users)
// ====================

$top_contributors = $conn->query("
    SELECT 
        u.user_id,
        u.username,
        u.first_name,
        u.last_name,
        u.role,
        COUNT(l.label_id) as label_count,
        SUM(CASE WHEN l.verification_status = 'approved' THEN 1 ELSE 0 END) as approved_count
    FROM users u
    LEFT JOIN labels l ON u.user_id = l.labeled_by
    WHERE u.is_active = 1
    GROUP BY u.user_id
    ORDER BY label_count DESC
    LIMIT 5
");

require_once '../../includes/header.php';
?>

<style>
.admin-dashboard {
    padding: 20px;
}

.stat-card {
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.stat-number {
    font-size: 2.5rem;
    font-weight: bold;
    margin: 10px 0;
}

.stat-label {
    font-size: 0.9rem;
    color: #6c757d;
    text-transform: uppercase;
    font-weight: 600;
    letter-spacing: 0.5px;
}

.stat-icon {
    font-size: 2.5rem;
    opacity: 0.3;
}

.section-card {
    background: white;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.section-title {
    font-size: 1.3rem;
    font-weight: 600;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #e9ecef;
}

.activity-item {
    padding: 12px;
    border-left: 3px solid #007bff;
    background: #f8f9fa;
    margin-bottom: 10px;
    border-radius: 4px;
    transition: all 0.2s;
}

.activity-item:hover {
    background: #e9ecef;
    border-left-color: #0056b3;
}

.activity-time {
    font-size: 0.85rem;
    color: #6c757d;
}

.activity-user {
    font-weight: 600;
    color: #495057;
}

.activity-action {
    color: #007bff;
    font-weight: 500;
}

.user-role-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
}

.role-admin { background: #dc3545; color: white; }
.role-microscopist { background: #007bff; color: white; }
.role-technician { background: #28a745; color: white; }
.role-researcher { background: #6f42c1; color: white; }
.role-viewer { background: #6c757d; color: white; }

.quick-action-btn {
    display: block;
    width: 100%;
    padding: 12px;
    margin-bottom: 10px;
    border-radius: 8px;
    text-align: left;
    transition: all 0.2s;
}

.quick-action-btn:hover {
    transform: translateX(5px);
}

.pending-badge {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.7; }
}

.progress-ring {
    width: 120px;
    height: 120px;
    margin: 0 auto;
}

.contributor-card {
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
    margin-bottom: 10px;
}

.contributor-stats {
    display: flex;
    gap: 15px;
    margin-top: 8px;
}

.contributor-stat {
    flex: 1;
    text-align: center;
    padding: 8px;
    background: white;
    border-radius: 4px;
}
</style>

<div class="admin-dashboard">
    
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-shield-alt"></i> Super Admin Dashboard</h2>
            <p class="text-muted">
                Welcome, <strong><?= htmlspecialchars($username) ?></strong> | 
                System Overview & Management
            </p>
        </div>
        <div class="col-md-4 text-end">
            <div class="badge bg-success p-3">
                <div class="fw-bold">Study Progress</div>
                <div class="h3 mb-0"><?= number_format($study_progress, 1) ?>%</div>
                <small><?= $stats['total_slides'] ?> / <?= $study_target ?> slides</small>
            </div>
        </div>
    </div>

    <!-- Key System Statistics -->
    <div class="row">
        <!-- Total Users -->
        <div class="col-lg-3 col-md-6">
            <div class="stat-card bg-primary text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Total Users</div>
                        <div class="stat-number"><?= $total_users ?></div>
                        <small><?= $active_users ?> active, <?= $inactive_users ?> inactive</small>
                    </div>
                    <i class="fas fa-users stat-icon"></i>
                </div>
            </div>
        </div>

        <!-- Total Labels -->
        <div class="col-lg-3 col-md-6">
            <div class="stat-card bg-success text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Total Labels</div>
                        <div class="stat-number"><?= number_format($stats['total_labels']) ?></div>
                        <small><?= $stats['labels_approved'] ?> approved</small>
                    </div>
                    <i class="fas fa-tags stat-icon"></i>
                </div>
            </div>
        </div>

        <!-- Pending Approvals -->
        <div class="col-lg-3 col-md-6">
            <div class="stat-card bg-warning text-dark">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Pending Approval</div>
                        <div class="stat-number pending-badge"><?= $stats['labels_pending'] + $stats['labels_needs_review'] ?></div>
                        <small>Need review</small>
                    </div>
                    <i class="fas fa-clock stat-icon"></i>
                </div>
            </div>
        </div>

        <!-- Unlabeled Images -->
        <div class="col-lg-3 col-md-6">
            <div class="stat-card bg-info text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Unlabeled Images</div>
                        <div class="stat-number"><?= number_format($stats['images_unlabeled']) ?></div>
                        <small>Ready for labeling</small>
                    </div>
                    <i class="fas fa-images stat-icon"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Secondary Stats -->
    <div class="row">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card border">
                <div class="stat-label">Patients</div>
                <div class="stat-number text-primary"><?= number_format($stats['total_patients']) ?></div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card border">
                <div class="stat-label">Slides</div>
                <div class="stat-number text-success"><?= number_format($stats['total_slides']) ?></div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card border">
                <div class="stat-label">Images</div>
                <div class="stat-number text-info"><?= number_format($stats['total_images']) ?></div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card border">
                <div class="stat-label">Adjudications</div>
                <div class="stat-number text-danger"><?= $stats['pending_adjudications'] ?></div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="row">
        
        <!-- Left Column -->
        <div class="col-lg-8">
            
            <!-- Recent Activity Log -->
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-history"></i> Recent Activity 
                    <span class="badge bg-secondary"><?= $recent_activity->num_rows ?></span>
                </h3>
                
                <?php if ($recent_activity->num_rows > 0): ?>
                    <?php while ($activity = $recent_activity->fetch_assoc()): ?>
                        <div class="activity-item">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="activity-user">
                                        <?= htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']) ?>
                                    </span>
                                    <span class="user-role-badge role-<?= $activity['role'] ?>">
                                        <?= $activity['role'] ?>
                                    </span>
                                    <br>
                                    <span class="activity-action"><?= ucfirst($activity['action']) ?></span>
                                    in <strong><?= $activity['table_name'] ?></strong>
                                    <?php if ($activity['record_id']): ?>
                                        (ID: <?= $activity['record_id'] ?>)
                                    <?php endif; ?>
                                    <br>
                                    <span class="activity-time">
                                        <i class="fas fa-clock"></i>
                                        <?= timeAgo($activity['created_at']) ?>
                                    </span>
                                    <?php if ($activity['ip_address']): ?>
                                        | <i class="fas fa-network-wired"></i> <?= $activity['ip_address'] ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                    
                    <div class="text-center mt-3">
                        <a href="/AI_TB/modules/admin/audit-logs.php" class="btn btn-outline-primary">
                            <i class="fas fa-list"></i> View All Activity Logs
                        </a>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No recent activity</p>
                <?php endif; ?>
            </div>

            <!-- Labels Pending Approval -->
            <?php if ($labels_for_review->num_rows > 0): ?>
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-check-double"></i> Labels Pending Approval
                    <span class="badge bg-warning text-dark"><?= $labels_for_review->num_rows ?></span>
                </h3>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Patient/Slide</th>
                                <th>Field</th>
                                <th>Label</th>
                                <th>Grade</th>
                                <th>Labeled By</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($label = $labels_for_review->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($label['patient_number']) ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($label['slide_code']) ?></small>
                                </td>
                                <td><?= $label['field_number'] ?></td>
                                <td>
                                    <span class="badge badge-<?= $label['label'] == 'positive' ? 'danger' : 'success' ?>">
                                        <?= strtoupper($label['label']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($label['label'] == 'positive'): ?>
                                        <span class="badge badge-danger"><?= $label['grade'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($label['labeled_by_name']) ?></td>
                                <td>
                                    <small><?= date('M d, H:i', strtotime($label['labeled_at'])) ?></small>
                                </td>
                                <td>
                                    <a href="/AI_TB/modules/labelling/review-labels.php?id=<?= $label['label_id'] ?>" 
                                       class="btn btn-sm btn-primary">
                                        Review
                                    </a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="text-center mt-3">
                    <a href="/AI_TB/modules/labelling/review-labels.php" class="btn btn-warning">
                        <i class="fas fa-check-double"></i> Review All Labels
                    </a>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right Column -->
        <div class="col-lg-4">
            
            <!-- Quick Admin Actions -->
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-bolt"></i> Quick Actions
                </h3>
                
                <a href="/AI_TB/modules/admin/users/add.php" class="btn btn-primary quick-action-btn">
                    <i class="fas fa-user-plus"></i> Add New User
                </a>
                
                <a href="/AI_TB/modules/admin/users/list.php" class="btn btn-outline-primary quick-action-btn">
                    <i class="fas fa-users-cog"></i> Manage Users
                </a>
                
                <a href="/AI_TB/modules/labelling/review-labels.php" class="btn btn-outline-warning quick-action-btn">
                    <i class="fas fa-check-double"></i> Review Labels
                    <?php if ($stats['labels_pending'] > 0): ?>
                        <span class="badge bg-warning float-end"><?= $stats['labels_pending'] ?></span>
                    <?php endif; ?>
                </a>
                
                <a href="/AI_TB/modules/admin/audit-logs.php" class="btn btn-outline-secondary quick-action-btn">
                    <i class="fas fa-history"></i> View Audit Logs
                </a>
                
                <a href="/AI_TB/modules/exports/export-labels.php" class="btn btn-outline-success quick-action-btn">
                    <i class="fas fa-download"></i> Export Data
                </a>
            </div>

            <!-- Users by Role -->
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-users"></i> Users by Role
                </h3>
                
                <?php foreach ($user_stats as $role_stat): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3 p-3 bg-light rounded">
                        <div>
                            <span class="user-role-badge role-<?= $role_stat['role'] ?>">
                                <?= ucfirst($role_stat['role']) ?>
                            </span>
                            <div class="mt-2">
                                <small class="text-muted">
                                    <?= $role_stat['active_7days'] ?> active (7 days)
                                </small>
                            </div>
                        </div>
                        <div class="text-end">
                            <h4 class="mb-0"><?= $role_stat['count'] ?></h4>
                            <small class="text-success"><?= $role_stat['active_count'] ?> active</small>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <a href="/AI_TB/modules/admin/users/list.php" class="btn btn-outline-primary btn-sm w-100">
                    View All Users
                </a>
            </div>

            <!-- Top Contributors -->
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-trophy"></i> Top Contributors
                </h3>
                
                <?php $rank = 1; ?>
                <?php while ($contributor = $top_contributors->fetch_assoc()): ?>
                    <div class="contributor-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <strong>#<?= $rank++ ?></strong>
                                <?= htmlspecialchars($contributor['first_name'] . ' ' . $contributor['last_name']) ?>
                                <br>
                                <span class="user-role-badge role-<?= $contributor['role'] ?>">
                                    <?= $contributor['role'] ?>
                                </span>
                            </div>
                        </div>
                        <div class="contributor-stats">
                            <div class="contributor-stat">
                                <strong><?= $contributor['label_count'] ?></strong>
                                <br>
                                <small class="text-muted">Labels</small>
                            </div>
                            <div class="contributor-stat">
                                <strong><?= $contributor['approved_count'] ?></strong>
                                <br>
                                <small class="text-success">Approved</small>
                            </div>
                            <?php if ($contributor['label_count'] > 0): ?>
                            <div class="contributor-stat">
                                <strong><?= round(($contributor['approved_count'] / $contributor['label_count']) * 100) ?>%</strong>
                                <br>
                                <small class="text-info">Accuracy</small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- Recent User Registrations -->
            <div class="section-card">
                <h3 class="section-title">
                    <i class="fas fa-user-plus"></i> Recent Users
                </h3>
                
                <?php while ($user = $recent_users->fetch_assoc()): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded">
                        <div>
                            <strong><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></strong>
                            <br>
                            <small class="text-muted">@<?= htmlspecialchars($user['username']) ?></small>
                            <br>
                            <span class="user-role-badge role-<?= $user['role'] ?>">
                                <?= $user['role'] ?>
                            </span>
                        </div>
                        <div class="text-end">
                            <?php if ($user['is_active']): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inactive</span>
                            <?php endif; ?>
                            <br>
                            <small class="text-muted"><?= timeAgo($user['created_at']) ?></small>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

        </div>
    </div>

</div>

<?php require_once '../../includes/footer.php'; ?>