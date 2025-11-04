<?php
/**
 * TB AI Platform - Approved Labels Gallery
 * Gallery of approved labeled images for review and export
 * 
 * Features:
 * - Grid/list view of approved images
 * - Filter by AFB grade, quality, labeler
 * - Search functionality
 * - Export labels for ML training
 * - Dataset statistics
 */

$pageTitle = "Approved Labels Gallery";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('labelling', 'read')) {
    $_SESSION['error'] = "You don't have permission to view the gallery.";
    header("Location: ../dashboard/");
    exit;
}

// View mode: grid or list
$view_mode = isset($_GET['view']) ? sanitize($_GET['view']) : 'grid';

// Filters
$grade_filter = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$quality_filter = isset($_GET['quality']) ? sanitize($_GET['quality']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Pagination
$records_per_page = ($view_mode === 'grid') ? 24 : 20;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

// Build WHERE clause
$where_clauses = ["l.verification_status = 'approved'"];
$params = [];
$param_types = "";

if ($grade_filter && in_array($grade_filter, ['negative', 'scanty', '1+', '2+', '3+'])) {
    $where_clauses[] = "l.grade = ?";
    $params[] = $grade_filter;
    $param_types .= "s";
}

if ($quality_filter && in_array($quality_filter, ['good', 'fair', 'poor'])) {
    $where_clauses[] = "l.image_quality = ?";
    $params[] = $quality_filter;
    $param_types .= "s";
}

if ($search) {
    $where_clauses[] = "(p.patient_number LIKE ? OR s.slide_code LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= "ss";
}

$where_sql = implode(" AND ", $where_clauses);

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM labels l 
              JOIN images i ON l.image_id = i.image_id
              JOIN slides s ON i.slide_id = s.slide_id
              JOIN patients p ON s.patient_id = p.patient_id
              WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Get approved labels
$sql = "SELECT 
    l.label_id,
    l.image_id,
    l.label,
    l.grade,
    l.image_quality,
    l.labeling_confidence,
    l.bacilli_count,
    l.verified_at,
    l.labeled_by,
    i.filepath,
    i.field_number,
    s.slide_code,
    s.sample_type,
    p.patient_number,
    u1.username as labeler_username,
    u2.username as verifier_username
FROM labels l
JOIN images i ON l.image_id = i.image_id
JOIN slides s ON i.slide_id = s.slide_id
JOIN patients p ON s.patient_id = p.patient_id
LEFT JOIN users u1 ON l.labeled_by = u1.user_id
LEFT JOIN users u2 ON l.verified_by = u2.user_id
WHERE $where_sql
ORDER BY l.verified_at DESC
LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$params[] = $records_per_page;
$params[] = $offset;
$param_types .= "ii";
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$labels = $stmt->get_result();

// Get statistics
$stats_stmt = $conn->query("
    SELECT 
        COUNT(*) as total_approved,
        SUM(CASE WHEN label = 'positive' THEN 1 ELSE 0 END) as positive,
        SUM(CASE WHEN label = 'negative' THEN 1 ELSE 0 END) as negative,
        SUM(CASE WHEN grade = 'scanty' THEN 1 ELSE 0 END) as scanty,
        SUM(CASE WHEN grade = '1+' THEN 1 ELSE 0 END) as grade_1plus,
        SUM(CASE WHEN grade = '2+' THEN 1 ELSE 0 END) as grade_2plus,
        SUM(CASE WHEN grade = '3+' THEN 1 ELSE 0 END) as grade_3plus,
        SUM(CASE WHEN image_quality = 'good' THEN 1 ELSE 0 END) as good_quality,
        SUM(CASE WHEN image_quality = 'fair' THEN 1 ELSE 0 END) as fair_quality,
        SUM(CASE WHEN image_quality = 'poor' THEN 1 ELSE 0 END) as poor_quality
    FROM labels l
    WHERE verification_status = 'approved'
");
$stats = $stats_stmt->fetch_assoc();

require_once '../../includes/header.php';
?>

<style>
.stats-card {
    background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
    color: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}

.stat-box {
    background: rgba(255,255,255,0.2);
    border-radius: 8px;
    padding: 15px;
    text-align: center;
}

.stat-box h3 {
    margin: 0;
    font-size: 28px;
    font-weight: bold;
}

.stat-box p {
    margin: 5px 0 0 0;
    font-size: 12px;
    opacity: 0.9;
}

.filter-bar {
    background: white;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.filter-group {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}

.view-toggle {
    display: flex;
    gap: 5px;
}

.view-toggle button {
    padding: 8px 15px;
    border: 1px solid #dee2e6;
    background: white;
    cursor: pointer;
    transition: all 0.3s;
}

.view-toggle button.active {
    background: #43e97b;
    color: white;
    border-color: #43e97b;
}

.gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.gallery-item {
    border: 2px solid #dee2e6;
    border-radius: 10px;
    overflow: hidden;
    transition: all 0.3s;
    background: white;
}

.gallery-item:hover {
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    transform: translateY(-5px);
    border-color: #43e97b;
}

.gallery-image {
    width: 100%;
    height: 200px;
    object-fit: cover;
    cursor: pointer;
}

.gallery-info {
    padding: 12px;
}

.gallery-info h6 {
    margin: 0 0 8px 0;
    font-size: 14px;
    font-weight: 600;
    color: #333;
}

.gallery-badges {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.gallery-badges .badge {
    font-size: 10px;
    padding: 3px 8px;
}

.gallery-meta {
    font-size: 11px;
    color: #6c757d;
}

.list-view {
    background: white;
    border-radius: 8px;
}

.list-item {
    display: flex;
    padding: 15px;
    border-bottom: 1px solid #f0f0f0;
    align-items: center;
    gap: 15px;
}

.list-item:hover {
    background: #f8f9fa;
}

.list-thumbnail {
    width: 100px;
    height: 100px;
    object-fit: cover;
    border-radius: 8px;
    cursor: pointer;
}

.list-details {
    flex: 1;
}

.pagination {
    display: flex;
    justify-content: center;
    gap: 5px;
    margin-top: 20px;
}

.pagination a {
    padding: 8px 12px;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    text-decoration: none;
    color: #495057;
}

.pagination a:hover {
    background: #43e97b;
    color: white;
    border-color: #43e97b;
}

.pagination a.active {
    background: #43e97b;
    color: white;
    border-color: #43e97b;
}

.label-badge-positive {
    background: #dc3545;
    color: white;
}

.label-badge-negative {
    background: #28a745;
    color: white;
}

.export-btn {
    position: fixed;
    bottom: 30px;
    right: 30px;
    padding: 15px 25px;
    background: #43e97b;
    color: white;
    border: none;
    border-radius: 50px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(67, 233, 123, 0.4);
    transition: all 0.3s;
}

.export-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(67, 233, 123, 0.5);
}
</style>

<div class="container-fluid">
    
    <!-- Statistics Card -->
    <div class="stats-card">
        <h4><i class="fas fa-images"></i> Approved Labels Statistics</h4>
        <div class="row mt-3">
            <div class="col-md-2">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['total_approved']); ?></h3>
                    <p>Total Approved</p>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['positive']); ?></h3>
                    <p>Positive</p>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['negative']); ?></h3>
                    <p>Negative</p>
                </div>
            </div>
            <div class="col-md-1">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['scanty']); ?></h3>
                    <p>Scanty</p>
                </div>
            </div>
            <div class="col-md-1">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['grade_1plus']); ?></h3>
                    <p>1+</p>
                </div>
            </div>
            <div class="col-md-1">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['grade_2plus']); ?></h3>
                    <p>2+</p>
                </div>
            </div>
            <div class="col-md-1">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['grade_3plus']); ?></h3>
                    <p>3+</p>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['good_quality']); ?></h3>
                    <p>Good Quality</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form method="GET" class="filter-group">
            <!-- Search -->
            <input type="text" 
                   name="search" 
                   class="form-control" 
                   style="max-width: 250px;"
                   placeholder="Search patient or slide..." 
                   value="<?php echo htmlspecialchars($search); ?>">
            
            <!-- Grade Filter -->
            <select name="grade" class="form-control" style="max-width: 150px;">
                <option value="">All Grades</option>
                <option value="negative" <?php echo $grade_filter === 'negative' ? 'selected' : ''; ?>>Negative</option>
                <option value="scanty" <?php echo $grade_filter === 'scanty' ? 'selected' : ''; ?>>Scanty</option>
                <option value="1+" <?php echo $grade_filter === '1+' ? 'selected' : ''; ?>>1+</option>
                <option value="2+" <?php echo $grade_filter === '2+' ? 'selected' : ''; ?>>2+</option>
                <option value="3+" <?php echo $grade_filter === '3+' ? 'selected' : ''; ?>>3+</option>
            </select>
            
            <!-- Quality Filter -->
            <select name="quality" class="form-control" style="max-width: 150px;">
                <option value="">All Quality</option>
                <option value="good" <?php echo $quality_filter === 'good' ? 'selected' : ''; ?>>Good</option>
                <option value="fair" <?php echo $quality_filter === 'fair' ? 'selected' : ''; ?>>Fair</option>
                <option value="poor" <?php echo $quality_filter === 'poor' ? 'selected' : ''; ?>>Poor</option>
            </select>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-filter"></i> Filter
            </button>
            
            <a href="gallery.php" class="btn btn-secondary">
                <i class="fas fa-redo"></i> Reset
            </a>
            
            <div style="margin-left: auto;" class="view-toggle">
                <button type="button" 
                        class="<?php echo $view_mode === 'grid' ? 'active' : ''; ?>"
                        onclick="window.location.href='?view=grid<?php echo $grade_filter ? '&grade=' . $grade_filter : ''; ?><?php echo $quality_filter ? '&quality=' . $quality_filter : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>'">
                    <i class="fas fa-th"></i> Grid
                </button>
                <button type="button"
                        class="<?php echo $view_mode === 'list' ? 'active' : ''; ?>"
                        onclick="window.location.href='?view=list<?php echo $grade_filter ? '&grade=' . $grade_filter : ''; ?><?php echo $quality_filter ? '&quality=' . $quality_filter : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>'">
                    <i class="fas fa-list"></i> List
                </button>
            </div>
        </form>
    </div>

    <!-- Results -->
    <?php if ($labels->num_rows > 0): ?>
        
        <?php if ($view_mode === 'grid'): ?>
            <!-- Grid View -->
            <div class="gallery-grid">
                <?php while ($label = $labels->fetch_assoc()): ?>
                    <div class="gallery-item">
                        <img src="<?php echo htmlspecialchars($label['image_path']); ?>" 
                             class="gallery-image" 
                             alt="Slide Image"
                             onclick="window.open('<?php echo htmlspecialchars($label['image_path']); ?>', '_blank')">
                        <div class="gallery-info">
                            <h6><?php echo htmlspecialchars($label['slide_code']); ?> - Field <?php echo $label['field_number']; ?></h6>
                            <div class="gallery-badges">
                                <span class="badge label-badge-<?php echo $label['label']; ?>">
                                    <?php echo strtoupper($label['label']); ?>
                                </span>
                                <?php if ($label['label'] == 'positive'): ?>
                                    <span class="badge badge-danger"><?php echo $label['grade']; ?></span>
                                <?php endif; ?>
                                <span class="badge badge-info"><?php echo ucfirst($label['image_quality']); ?></span>
                            </div>
                            <div class="gallery-meta">
                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($label['labeler_username']); ?><br>
                                <i class="fas fa-check"></i> <?php echo date('M d, Y', strtotime($label['verified_at'])); ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
            
        <?php else: ?>
            <!-- List View -->
            <div class="list-view">
                <?php while ($label = $labels->fetch_assoc()): ?>
                    <div class="list-item">
                        <img src="<?php echo htmlspecialchars($label['image_path']); ?>" 
                             class="list-thumbnail" 
                             alt="Slide Image"
                             onclick="window.open('<?php echo htmlspecialchars($label['image_path']); ?>', '_blank')">
                        
                        <div class="list-details">
                            <h6>
                                <?php echo htmlspecialchars($label['patient_number']); ?> - 
                                <?php echo htmlspecialchars($label['slide_code']); ?> 
                                (Field <?php echo $label['field_number']; ?>)
                            </h6>
                            <div class="mb-2">
                                <span class="badge label-badge-<?php echo $label['label']; ?>">
                                    <?php echo strtoupper($label['label']); ?>
                                </span>
                                <?php if ($label['label'] == 'positive'): ?>
                                    <span class="badge badge-danger"><?php echo $label['grade']; ?></span>
                                <?php endif; ?>
                                <span class="badge badge-info"><?php echo ucfirst($label['image_quality']); ?></span>
                                <span class="badge badge-secondary"><?php echo ucfirst($label['labeling_confidence']); ?></span>
                            </div>
                            <small class="text-muted">
                                Labeled by: <?php echo htmlspecialchars($label['labeler_username']); ?> | 
                                Verified by: <?php echo htmlspecialchars($label['verifier_username']); ?> | 
                                Approved: <?php echo date('M d, Y H:i', strtotime($label['verified_at'])); ?>
                            </small>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&view=<?php echo $view_mode; ?><?php echo $grade_filter ? '&grade=' . $grade_filter : ''; ?><?php echo $quality_filter ? '&quality=' . $quality_filter : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>

                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                    <a href="?page=<?php echo $i; ?>&view=<?php echo $view_mode; ?><?php echo $grade_filter ? '&grade=' . $grade_filter : ''; ?><?php echo $quality_filter ? '&quality=' . $quality_filter : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" 
                       class="<?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&view=<?php echo $view_mode; ?><?php echo $grade_filter ? '&grade=' . $grade_filter : ''; ?><?php echo $quality_filter ? '&quality=' . $quality_filter : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="card">
            <div class="card-body text-center py-5">
                <i class="fas fa-images" style="font-size: 64px; color: #dee2e6;"></i>
                <h4 class="mt-3">No Approved Labels Found</h4>
                <p class="text-muted">
                    <?php if ($grade_filter || $quality_filter || $search): ?>
                        No labels match your filters. <a href="gallery.php">Clear filters</a>
                    <?php else: ?>
                        No labels have been approved yet.
                    <?php endif; ?>
                </p>
            </div>
        </div>
    <?php endif; ?>

</div>

<!-- Export Button (if user has permission) -->
<?php if (hasPermission('labelling', 'export')): ?>
    <button class="export-btn" onclick="window.location.href='api/export-labels.php'">
        <i class="fas fa-download"></i> Export Dataset
    </button>
<?php endif; ?>

<?php require_once '../../includes/footer.php'; ?>