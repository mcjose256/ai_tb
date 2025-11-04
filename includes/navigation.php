<?php
/**
 * Navigation Bar - TB AI Validation Platform
 * Minimal medical design with soft, professional colors
 */

// Get current module for active highlighting
$current_module = basename(dirname($_SERVER['PHP_SELF']));
// We already have getCurrentUserRole() from session.php and isAdmin() from permissions.php
// No need to redeclare $user_role here if getCurrentUserRole() is used later.
// However, if you prefer using $user_role, make sure it pulls from getCurrentUserRole()
$user_role = getCurrentUserRole() ?? 'guest'; 
?>

<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top border-bottom">
    <div class="container-fluid px-4">
        <!-- Brand/Logo -->
        <a class="navbar-brand d-flex align-items-center" href="/AI_TB/modules/dashboard/index.php">
            <div class="brand-icon">
                <i class="fas fa-microscope"></i>
            </div>
            <div class="ms-2">
                <div class="brand-title">TB AI Platform</div>
                <div class="brand-subtitle">MRRH Research</div>
            </div>
        </a>
        
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav mx-auto">
                <!-- Dashboard (General User) -->
                <li class="nav-item">
                    <a class="nav-link <?= $current_module == 'dashboard' ? 'active' : '' ?>" 
                       href="/AI_TB/modules/dashboard/index.php">
                        <i class="fas fa-th-large"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <!-- Quick Actions (remains the same) -->
                <?php if (hasPermission('slides', 'create')): ?>
                <li class="nav-item">
                    <a class="nav-link" href="/AI_TB/modules/slides/add.php">
                        <i class="fas fa-plus-circle"></i>
                        <span>Register Slide</span>
                    </a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('images', 'create')): ?>
                <li class="nav-item">
                    <a class="nav-link" href="/AI_TB/modules/images/upload.php">
                        <i class="fas fa-upload"></i>
                        <span>Upload</span>
                    </a>
                </li>
                <?php endif; ?>

                <!-- NEW: Administration Dropdown (only for Admins) -->
                <?php if (isAdmin()): // Check if the current user is an 'admin' (super admin) ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= $current_module == 'admin' || $current_module == 'users' || $current_module == 'labelling' && (strpos($_SERVER['REQUEST_URI'], 'review-labels.php') !== false) ? 'active' : '' ?>" 
                       href="#" id="adminDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-cog"></i>
                        <span>Administration</span>
                    </a>
                    <ul class="dropdown-menu border-0 shadow-sm" aria-labelledby="adminDropdown">
                        <!-- Super Admin Dashboard Link -->
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/admin/dashboard.php">
                                <i class="fas fa-tachometer-alt fa-fw me-2"></i> Super Admin Dashboard
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        
                        <!-- User Management Links -->
                        <?php if (hasPermission('users', 'read')): ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/admin/users/list.php">
                                <i class="fas fa-users-cog fa-fw me-2"></i> Manage Users
                            </a>
                        </li>
                        <?php endif; ?>

                        <!-- Label Approval Link -->
                        <?php if (canReviewLabels()): // Using the helper function from permissions.php ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/labelling/review-labels.php">
                                <i class="fas fa-check-double fa-fw me-2"></i> Review Labels
                            </a>
                        </li>
                        <?php endif; ?>

                        <?php if (hasPermission('system', 'manage')): ?>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/admin/audit-logs.php">
                                <i class="fas fa-history fa-fw me-2"></i> Audit Logs
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="/AI_TB/modules/admin/settings.php">
                                <i class="fas fa-sliders-h fa-fw me-2"></i> System Settings
                            </a>
                        </li>
                        <?php endif; ?>
                        <!-- Add other admin-specific links here, protected by hasPermission() -->
                    </ul>
                </li>
                <?php endif; ?>
            </ul>

            <!-- Right Side (remains mostly the same, ensuring $conn is available) -->
            <ul class="navbar-nav ms-auto"> <!-- Added ms-auto here to push to the right -->
                <?php 
                // Ensure $conn is available for these queries if not globally scoped
                // If config/database.php is included earlier, $conn should be globally available.
                // If not, you might need to pass $conn or ensure it's in scope.
                // Given your dashboard.php, it's globally available when required.
                ?>

                <!-- Pending Adjudications -->
                <?php if (hasPermission('adjudication', 'read')): ?>
                    <?php
                    // Re-fetch pending adjudications if needed, or pass from dashboard if it's always included.
                    // For standalone navigation, it's safer to fetch it here.
                    global $conn; // Make sure $conn is accessible
                    $pending_adj = 0;
                    if ($conn) {
                         $pending_adj = $conn->query("SELECT COUNT(*) as cnt FROM adjudication_results WHERE final_result IS NULL")->fetch_assoc()['cnt'] ?? 0;
                    }
                   
                    if ($pending_adj > 0):
                    ?>
                    <li class="nav-item">
                        <a class="nav-link position-relative" href="/AI_TB/modules/adjudication/list.php" title="Pending Adjudications">
                            <i class="fas fa-bell"></i>
                            <span class="notification-badge"><?= $pending_adj ?></span>
                        </a>
                    </li>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Study Progress -->
                <li class="nav-item">
                    <a class="nav-link study-progress" href="/AI_TB/modules/reports/study-progress.php" title="Study Progress">
                        <?php
                        global $conn; // Make sure $conn is accessible
                        $total_slides = 0;
                        if ($conn) {
                            $total_slides = $conn->query("SELECT COUNT(*) as cnt FROM slides")->fetch_assoc()['cnt'] ?? 0;
                        }
                        $study_target = 512; // Defined in dashboard, but might be needed here too
                        $progress = min(100, ($total_slides / $study_target) * 100);
                        ?>
                        <i class="fas fa-chart-line"></i>
                        <span><?= $total_slides ?>/<?= $study_target ?></span>
                    </a>
                </li>

                <!-- User Profile/Logout Dropdown -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-user-circle"></i>
                        <span><?= htmlspecialchars(getCurrentUserName()) ?> (<?= htmlspecialchars(getRoleName(getCurrentUserRole())) ?>)</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-sm" aria-labelledby="userDropdown">
                        <li><a class="dropdown-item" href="#"><i class="fas fa-user fa-fw me-2"></i> Profile</a></li>
                        <li><a class="dropdown-item" href="#"><i class="fas fa-cogs fa-fw me-2"></i> Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item logout-link" href="/AI_TB/logout.php">
                                <i class="fas fa-sign-out-alt fa-fw me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Breadcrumb (remains the same) -->
<?php if ($current_module != 'dashboard'): ?>
<nav aria-label="breadcrumb" class="breadcrumb-nav">
    <div class="container-fluid px-4">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item">
                <a href="/AI_TB/modules/dashboard/index.php">
                    <i class="fas fa-home"></i> Home
                </a>
            </li>
            <?php
            $module_names = [
                'patients' => 'Patients',
                'slides' => 'Slides',
                'images' => 'Images',
                'microscopy' => 'Microscopy',
                'ai_analysis' => 'AI Analysis',
                'adjudication' => 'Adjudication',
                'reports' => 'Reports',
                'admin' => 'Administration', // Ensure 'admin' is in here
                'labelling' => 'Image Labelling' // Ensure 'labelling' is in here
            ];
            $module_name = $module_names[$current_module] ?? ucfirst(str_replace('_', ' ', $current_module));
            ?>
            <li class="breadcrumb-item active">
                <?= $module_name ?>
            </li>
        </ol>
    </div>
</nav>
<?php endif; ?>

<style>
/* Your existing styles remain */
/* Soft Medical Color Palette */
:root {
    --medical-blue: #4A90E2;
    --medical-teal: #5DADE2;
    --medical-green: #48C774;
    --medical-gray: #7F8C8D;
    --medical-light: #F8FAFB;
    --medical-border: #E8EEF1;
    --medical-text: #2C3E50;
    --medical-text-light: #7F8C8D;
}

/* Navigation Bar */
.navbar {
    height: 65px;
    background: #FFFFFF !important;
    border-bottom: 1px solid var(--medical-border);
}

/* Brand */
.brand-icon {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, var(--medical-blue), var(--medical-teal));
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.2rem;
    box-shadow: 0 2px 8px rgba(74, 144, 226, 0.2);
}

.brand-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--medical-text);
    line-height: 1.2;
}

.brand-subtitle {
    font-size: 0.7rem;
    color: var(--medical-text-light);
    font-weight: 400;
}

.navbar-brand:hover .brand-title {
    color: var(--medical-blue);
}

/* Navigation Links */
.navbar-nav .nav-link {
    padding: 0.5rem 1rem;
    margin: 0 0.25rem;
    border-radius: 8px;
    color: var(--medical-text);
    font-weight: 500;
    font-size: 0.9rem;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.navbar-nav .nav-link i {
    font-size: 1rem;
    opacity: 0.8;
}

.navbar-nav .nav-link:hover {
    background: var(--medical-light);
    color: var(--medical-blue);
}

.navbar-nav .nav-link:hover i {
    opacity: 1;
}

.navbar-nav .nav-link.active {
    background: linear-gradient(135deg, rgba(74, 144, 226, 0.1), rgba(93, 173, 226, 0.1));
    color: var(--medical-blue);
    font-weight: 600;
}

.navbar-nav .nav-link.active i {
    opacity: 1;
}

/* Notification Badge */
.notification-badge {
    position: absolute;
    top: 8px;
    right: 8px;
    background: linear-gradient(135deg, #FF6B6B, #EE5A6F);
    color: white;
    font-size: 0.65rem;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 10px;
    min-width: 18px;
    text-align: center;
    box-shadow: 0 2px 4px rgba(238, 90, 111, 0.3);
}

/* Study Progress */
.study-progress {
    background: var(--medical-light) !important;
    border: 1px solid var(--medical-border);
}

.study-progress:hover {
    background: #E8F4F8 !important;
    border-color: var(--medical-teal);
}

/* Logout Button */
.logout-link {
    color: var(--medical-text) !important;
}

.logout-link:hover {
    background: #FFF5F5 !important;
    color: #E53E3E !important;
}

.logout-link:hover i {
    color: #E53E3E;
}

/* Breadcrumb */
.breadcrumb-nav {
    background: var(--medical-light);
    border-bottom: 1px solid var(--medical-border);
    padding: 0.75rem 0;
}

.breadcrumb {
    background: transparent;
    font-size: 0.85rem;
}

.breadcrumb-item a {
    color: var(--medical-text-light);
    text-decoration: none;
    transition: color 0.2s;
}

.breadcrumb-item a:hover {
    color: var(--medical-blue);
}

.breadcrumb-item.active {
    color: var(--medical-text);
    font-weight: 500;
}

.breadcrumb-item + .breadcrumb-item::before {
    content: "›";
    color: var(--medical-text-light);
}

.breadcrumb-item i {
    font-size: 0.9rem;
}

/* Mobile Responsiveness */
@media (max-width: 991px) {
    .navbar-nav {
        padding: 1rem 0;
    }
    
    .navbar-nav .nav-link {
        margin: 0.25rem 0;
    }
}

/* Smooth Animations */
.nav-link, .dropdown-item, .brand-icon {
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Focus States for Accessibility */
.nav-link:focus,
.dropdown-item:focus {
    outline: 2px solid var(--medical-blue);
    outline-offset: 2px;
}
</style>