<?php
/**
 * Dashboard - TB AI Validation Platform
 * Main hub for all modules and quick stats
 */

$pageTitle = "Dashboard";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Get user role - check different possible session variable names
$user_role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
$username = $_SESSION['username'] ?? $_SESSION['user_name'] ?? $_SESSION['name'] ?? 'User';

// Get statistics
$stats = [
    'patients' => $conn->query("SELECT COUNT(*) as cnt FROM patients WHERE is_active = 1")->fetch_assoc()['cnt'] ?? 0,
    'slides' => $conn->query("SELECT COUNT(*) as cnt FROM slides")->fetch_assoc()['cnt'] ?? 0,
    'images' => $conn->query("SELECT COUNT(*) as cnt FROM images")->fetch_assoc()['cnt'] ?? 0,
    'microscopy' => $conn->query("SELECT COUNT(*) as cnt FROM microscopy_results")->fetch_assoc()['cnt'] ?? 0,
    'ai_results' => $conn->query("SELECT COUNT(*) as cnt FROM ai_results")->fetch_assoc()['cnt'] ?? 0,
    'adjudications' => $conn->query("SELECT COUNT(*) as cnt FROM adjudication_results")->fetch_assoc()['cnt'] ?? 0,
    'pending_adjudications' => $conn->query("SELECT COUNT(*) as cnt FROM adjudication_results WHERE final_result IS NULL")->fetch_assoc()['cnt'] ?? 0,
    'images_pending_qc' => $conn->query("SELECT COUNT(*) as cnt FROM images WHERE status = 'uploaded'")->fetch_assoc()['cnt'] ?? 0,
    'images_pending_approval' => $conn->query("SELECT COUNT(*) as cnt FROM images WHERE status = 'quality_checked'")->fetch_assoc()['cnt'] ?? 0
];

// Study progress
$study_target = 512;
$study_progress = min(100, ($stats['slides'] / $study_target) * 100);

// Recent activity
$recent_slides = $conn->query("SELECT slide_code, created_at, status FROM slides ORDER BY created_at DESC LIMIT 5");

include '../../includes/header.php';
//include '../../includes/navigation.php';
?>

<div class="container-fluid mt-4">
    <!-- Welcome Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2>
                <i class="fas fa-home"></i> Dashboard
            </h2>
            <p class="text-muted mb-0">
                Welcome back, <strong><?= htmlspecialchars($username) ?></strong>
                <br>
                <small>TB AI Validation Study - Mbarara Regional Referral Hospital</small>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <div class="badge bg-info text-dark p-3">
                <div class="fw-bold">Study Progress</div>
                <div class="h3 mb-0"><?= number_format($study_progress, 1) ?>%</div>
                <small><?= $stats['slides'] ?> / <?= $study_target ?> slides</small>
            </div>
        </div>
    </div>

    <!-- Key Stats Cards -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50 mb-1">Patients</h6>
                            <h2 class="mb-0"><?= number_format($stats['patients']) ?></h2>
                        </div>
                        <div>
                            <i class="fas fa-users fa-3x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50 mb-1">Slides</h6>
                            <h2 class="mb-0"><?= number_format($stats['slides']) ?></h2>
                        </div>
                        <div>
                            <i class="fas fa-microscope fa-3x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-white-50 mb-1">Images</h6>
                            <h2 class="mb-0"><?= number_format($stats['images']) ?></h2>
                        </div>
                        <div>
                            <i class="fas fa-images fa-3x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 mb-3">
            <div class="card bg-warning text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1">AI Analyses</h6>
                            <h2 class="mb-0"><?= number_format($stats['ai_results']) ?></h2>
                        </div>
                        <div>
                            <i class="fas fa-robot fa-3x opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Cards (Pending Actions) -->
    <?php if ($stats['pending_adjudications'] > 0 || $stats['images_pending_qc'] > 0 || $stats['images_pending_approval'] > 0): ?>
    <div class="row mb-4">
        <?php if ($stats['pending_adjudications'] > 0): ?>
        <div class="col-md-4 mb-3">
            <div class="alert alert-danger d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-gavel fa-2x"></i>
                    <strong class="ms-2"><?= $stats['pending_adjudications'] ?></strong> Pending Adjudications
                </div>
                <a href="../adjudication/list.php" class="btn btn-sm btn-danger">
                    Review <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($stats['images_pending_qc'] > 0 && hasPermission('images', 'quality_check')): ?>
        <div class="col-md-4 mb-3">
            <div class="alert alert-warning d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-check-circle fa-2x"></i>
                    <strong class="ms-2"><?= $stats['images_pending_qc'] ?></strong> Images Need QC
                </div>
                <a href="../images/quality-check.php" class="btn btn-sm btn-warning">
                    Check <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($stats['images_pending_approval'] > 0 && hasPermission('images', 'approve')): ?>
        <div class="col-md-4 mb-3">
            <div class="alert alert-info d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-user-check fa-2x"></i>
                    <strong class="ms-2"><?= $stats['images_pending_approval'] ?></strong> Images to Approve
                </div>
                <a href="../images/approve.php" class="btn btn-sm btn-info">
                    Approve <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Main Module Cards -->
    <div class="row">
        <!-- Patients Module -->
        <?php if (hasPermission('patients', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-primary">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-users"></i> Patients
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Manage patient records and demographics</p>
                    <div class="d-grid gap-2">
                        <a href="../patients/list.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-list"></i> View All
                        </a>
                        <?php if (hasPermission('patients', 'create')): ?>
                        <a href="../patients/add.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus"></i> Add New
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Slides Module -->
        <?php if (hasPermission('slides', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-success">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-microscope"></i> Slides
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Register and manage ZN-stained slides</p>
                    <div class="d-grid gap-2">
                        <a href="../slides/list.php" class="btn btn-outline-success btn-sm">
                            <i class="fas fa-list"></i> View All
                        </a>
                        <?php if (hasPermission('slides', 'create')): ?>
                        <a href="../slides/add.php" class="btn btn-success btn-sm">
                            <i class="fas fa-plus"></i> Register Slide
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Images Module -->
        <?php if (hasPermission('images', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-info">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-images"></i> Images
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Upload and manage digitized images</p>
                    <div class="d-grid gap-2">
                        <a href="../images/list.php" class="btn btn-outline-info btn-sm">
                            <i class="fas fa-list"></i> Gallery
                        </a>
                        <?php if (hasPermission('images', 'create')): ?>
                        <a href="../images/upload.php" class="btn btn-info btn-sm">
                            <i class="fas fa-upload"></i> Upload
                        </a>
                        <?php endif; ?>
                        <?php if (hasPermission('images', 'quality_check')): ?>
                        <a href="../images/quality-check.php" class="btn btn-outline-info btn-sm">
                            <i class="fas fa-check"></i> Quality Check
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Microscopy Module -->
        <?php if (hasPermission('microscopy', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-warning">
                <div class="card-header bg-warning">
                    <h5 class="mb-0">
                        <i class="fas fa-microscope"></i> Microscopy
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Record manual microscopy results</p>
                    <div class="d-grid gap-2">
                        <a href="../microscopy/list.php" class="btn btn-outline-warning btn-sm">
                            <i class="fas fa-list"></i> View Results
                        </a>
                        <?php if (hasPermission('microscopy', 'create')): ?>
                        <a href="../microscopy/entry-form.php" class="btn btn-warning btn-sm">
                            <i class="fas fa-edit"></i> Enter Results
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <!-- Labelling Module -->
<?php if (hasPermission('labelling', 'read')): ?>
<div class="col-lg-3 col-md-4 col-sm-6 mb-4">
    <div class="card h-100 border-info">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">
                <i class="fas fa-tags"></i> Image Labelling
            </h5>
        </div>
        <div class="card-body">
            <p class="card-text text-muted">Label and annotate TB microscopy images</p>
            <div class="d-grid gap-2">
                <a href="../labelling/gallery.php" class="btn btn-outline-info btn-sm">
                    <i class="fas fa-images"></i> Gallery
                </a>
                <?php if (hasPermission('labelling', 'create')): ?>
                <a href="../labelling/label.php" class="btn btn-info btn-sm">
                    <i class="fas fa-tag"></i> Start Labelling
                </a>
                <?php endif; ?>
                <a href="../labelling/my-labels.php" class="btn btn-outline-info btn-sm">
                    <i class="fas fa-list"></i> My Labels
                </a>
                <?php if (hasPermission('labelling', 'review')): ?>
                <a href="../labelling/review-labels.php" class="btn btn-outline-warning btn-sm">
                    <i class="fas fa-check-double"></i> Review Labels
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

        <!-- AI Analysis Module -->
        <?php if (hasPermission('ai_analysis', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-secondary">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-robot"></i> AI Analysis
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Run AI models (ResNet/DenseNet)</p>
                    <div class="d-grid gap-2">
                        <a href="../ai_analysis/list.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-list"></i> View Results
                        </a>
                        <?php if (hasPermission('ai_analysis', 'create')): ?>
                        <a href="../ai_analysis/run.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-play"></i> Run Analysis
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Adjudication Module -->
        <?php if (hasPermission('adjudication', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-gavel"></i> Adjudication
                        <?php if ($stats['pending_adjudications'] > 0): ?>
                            <span class="badge bg-warning text-dark float-end">
                                <?= $stats['pending_adjudications'] ?>
                            </span>
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Expert review of discordant results</p>
                    <div class="d-grid gap-2">
                        <a href="../adjudication/list.php" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-list"></i> View Cases
                        </a>
                        <?php if (hasPermission('adjudication', 'create')): ?>
                        <a href="../adjudication/pending.php" class="btn btn-danger btn-sm">
                            <i class="fas fa-exclamation-triangle"></i> Pending (<?= $stats['pending_adjudications'] ?>)
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Reports Module -->
        <?php if (hasPermission('reports', 'read')): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-dark">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-bar"></i> Reports
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">Study analytics and exports</p>
                    <div class="d-grid gap-2">
                        <a href="../reports/study-progress.php" class="btn btn-outline-dark btn-sm">
                            <i class="fas fa-tasks"></i> Study Progress
                        </a>
                        <a href="../reports/diagnostic-accuracy.php" class="btn btn-outline-dark btn-sm">
                            <i class="fas fa-bullseye"></i> Diagnostic Accuracy
                        </a>
                        <a href="../reports/export.php" class="btn btn-dark btn-sm">
                            <i class="fas fa-download"></i> Export Data
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Admin Module -->
        <?php if ($user_role == 'admin' || $user_role == 'super_admin'): ?>
        <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
            <div class="card h-100 border-secondary">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-cog"></i> Administration
                    </h5>
                </div>
                <div class="card-body">
                    <p class="card-text text-muted">System settings and user management</p>
                    <div class="d-grid gap-2">
                        <a href="../admin/users.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-users-cog"></i> Manage Users
                        </a>
                        <a href="../admin/audit-logs.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-history"></i> Audit Logs
                        </a>
                        <a href="../admin/settings.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-sliders-h"></i> Settings
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Recent Activity -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-clock"></i> Recent Activity
                    </h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Slide Code</th>
                                    <th>Date Registered</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($recent_slides && $recent_slides->num_rows > 0): ?>
                                    <?php while ($slide = $recent_slides->fetch_assoc()): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></td>
                                            <td><?= date('d M Y H:i', strtotime($slide['created_at'])) ?></td>
                                            <td>
                                                <?php
                                                $status_colors = [
                                                    'pending' => 'secondary',
                                                    'digitized' => 'info',
                                                    'analyzed' => 'primary',
                                                    'reviewed' => 'warning',
                                                    'adjudicated' => 'success',
                                                    'excluded' => 'danger'
                                                ];
                                                $color = $status_colors[$slide['status']] ?? 'secondary';
                                                ?>
                                                <span class="badge bg-<?= $color ?>">
                                                    <?= ucfirst($slide['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="../slides/view.php?id=<?= $slide['slide_id'] ?? '' ?>" class="btn btn-sm btn-outline-primary">
                                                    View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted">No recent activity</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>