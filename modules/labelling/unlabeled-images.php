<?php
/**
 * Unlabeled Images - Browse & Label
 * TB AI Validation Platform - MRRH
 * 
 * Shows ALL unlabeled images in the system (not just user's own)
 * Users can browse and immediately label images
 */

$pageTitle = "Unlabeled Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission to label
if (!hasPermission('labelling', 'create')) {
    $_SESSION['error'] = "You don't have permission to label images.";
    header("Location: ../dashboard/index.php");
    exit;
}

$user_id = getCurrentUserId();

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 24; // Show 24 images per page (grid layout)
$offset = ($page - 1) * $per_page;

// Filters
$slide_filter = isset($_GET['slide']) ? sanitize($_GET['slide']) : '';
$patient_filter = isset($_GET['patient']) ? sanitize($_GET['patient']) : '';
$quality_filter = isset($_GET['quality']) ? sanitize($_GET['quality']) : '';

// Build WHERE clause
$where_conditions = ["l.label_id IS NULL"]; // Only unlabeled images
$params = [];
$types = "";

if ($slide_filter) {
    $where_conditions[] = "s.slide_code LIKE ?";
    $params[] = "%{$slide_filter}%";
    $types .= "s";
}

if ($patient_filter) {
    $where_conditions[] = "p.patient_number LIKE ?";
    $params[] = "%{$patient_filter}%";
    $types .= "s";
}

if ($quality_filter && in_array($quality_filter, ['excellent', 'good', 'acceptable', 'poor'])) {
    $where_conditions[] = "i.overall_quality = ?";
    $params[] = $quality_filter;
    $types .= "s";
}

$where_clause = implode(" AND ", $where_conditions);

// Count total unlabeled images
$count_sql = "
    SELECT COUNT(*) as total
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_records = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total_records / $per_page);

// Get unlabeled images
$sql = "
    SELECT 
        i.image_id,
        i.filename,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        i.magnification,
        i.overall_quality,
        i.uploaded_at,
        s.slide_id,
        s.slide_code,
        s.sample_type,
        p.patient_id,
        p.patient_number
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$where_clause}
    ORDER BY i.uploaded_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$images = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get quick stats
$stats = [
    'total_unlabeled' => $total_records,
    'excellent_quality' => $conn->query("
        SELECT COUNT(*) as cnt 
        FROM images i 
        LEFT JOIN labels l ON i.image_id = l.image_id 
        WHERE l.label_id IS NULL AND i.overall_quality = 'excellent'
    ")->fetch_assoc()['cnt'] ?? 0,
    'my_labels_today' => $conn->query("
        SELECT COUNT(*) as cnt 
        FROM labels 
        WHERE labeled_by = {$user_id} AND DATE(labeled_at) = CURDATE()
    ")->fetch_assoc()['cnt'] ?? 0
];

require_once '../../includes/header.php';
?>

<style>
.unlabeled-images-page {
    padding: 20px;
}

.stats-bar {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.stat-item {
    text-align: center;
}

.stat-number {
    font-size: 2.5rem;
    font-weight: bold;
    display: block;
}

.stat-label {
    font-size: 0.9rem;
    opacity: 0.9;
}

.filters-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    margin-bottom: 25px;
}

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.image-card {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    cursor: pointer;
}

.image-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
}

.image-container {
    position: relative;
    width: 100%;
    height: 200px;
    background: #f8f9fa;
    overflow: hidden;
}

.image-container img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s;
}

.image-card:hover .image-container img {
    transform: scale(1.1);
}

.quality-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    backdrop-filter: blur(10px);
}

.quality-excellent { background: rgba(40, 167, 69, 0.9); color: white; }
.quality-good { background: rgba(23, 162, 184, 0.9); color: white; }
.quality-acceptable { background: rgba(255, 193, 7, 0.9); color: #333; }
.quality-poor { background: rgba(220, 53, 69, 0.9); color: white; }

.image-info {
    padding: 15px;
}

.image-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid #e9ecef;
    font-size: 0.85rem;
    color: #6c757d;
}

.label-btn {
    width: 100%;
    padding: 10px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    transition: all 0.3s;
}

.label-btn:hover {
    background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
}

.empty-state-icon {
    font-size: 80px;
    color: #dee2e6;
    margin-bottom: 20px;
}

.pagination {
    justify-content: center;
    margin-top: 30px;
}
</style>

<div class="unlabeled-images-page">
    
    <!-- Header & Stats -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="stats-bar">
                <div class="row">
                    <div class="col-md-4 stat-item">
                        <span class="stat-number"><?= number_format($stats['total_unlabeled']) ?></span>
                        <span class="stat-label">Unlabeled Images</span>
                    </div>
                    <div class="col-md-4 stat-item">
                        <span class="stat-number"><?= number_format($stats['excellent_quality']) ?></span>
                        <span class="stat-label">Excellent Quality</span>
                    </div>
                    <div class="col-md-4 stat-item">
                        <span class="stat-number"><?= number_format($stats['my_labels_today']) ?></span>
                        <span class="stat-label">Your Labels Today</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filters-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">
                <i class="fas fa-filter"></i> Filter Images
            </h5>
            <a href="unlabeled-images.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-times"></i> Clear Filters
            </a>
        </div>

        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Patient Number</label>
                <input type="text" name="patient" class="form-control" 
                       placeholder="Search patient..." 
                       value="<?= htmlspecialchars($patient_filter) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Slide Code</label>
                <input type="text" name="slide" class="form-control" 
                       placeholder="Search slide..." 
                       value="<?= htmlspecialchars($slide_filter) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Image Quality</label>
                <select name="quality" class="form-select">
                    <option value="">All Qualities</option>
                    <option value="excellent" <?= $quality_filter === 'excellent' ? 'selected' : '' ?>>Excellent</option>
                    <option value="good" <?= $quality_filter === 'good' ? 'selected' : '' ?>>Good</option>
                    <option value="acceptable" <?= $quality_filter === 'acceptable' ? 'selected' : '' ?>>Acceptable</option>
                    <option value="poor" <?= $quality_filter === 'poor' ? 'selected' : '' ?>>Poor</option>
                </select>
            </div>

            <div class="col-12 text-end">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>

    <!-- Image Grid -->
    <?php if (empty($images)): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fas fa-check-circle text-success"></i>
            </div>
            <h3>No Unlabeled Images Found!</h3>
            <p class="text-muted">
                <?php if ($slide_filter || $patient_filter || $quality_filter): ?>
                    No images match your current filters. Try adjusting your search criteria.
                <?php else: ?>
                    All images have been labeled! Great work! 🎉
                <?php endif; ?>
            </p>
            <a href="labeled-images.php" class="btn btn-primary mt-3">
                <i class="fas fa-tags"></i> View Labeled Images
            </a>
        </div>
    <?php else: ?>
        <div class="row mb-3">
            <div class="col-12">
                <h5>
                    Showing <?= count($images) ?> of <?= number_format($total_records) ?> unlabeled images
                    (Page <?= $page ?> of <?= $total_pages ?>)
                </h5>
            </div>
        </div>

        <div class="image-grid">
            <?php foreach ($images as $image): ?>
                <div class="image-card">
                    <div class="image-container">
                        <?php
                        $img_src = !empty($image['thumbnail_path']) ? 
                                   '../../' . ltrim($image['thumbnail_path'], '/') : 
                                   '../../' . ltrim($image['filepath'], '/');
                        ?>
                        <img src="<?= htmlspecialchars($img_src) ?>" 
                             alt="Field <?= $image['field_number'] ?>"
                             onerror="this.src='../../assets/images/no-image.png';">
                        
                        <span class="quality-badge quality-<?= $image['overall_quality'] ?>">
                            <?= ucfirst($image['overall_quality']) ?>
                        </span>
                    </div>

                    <div class="image-info">
                        <h6 class="mb-1">
                            <i class="fas fa-user"></i>
                            <?= htmlspecialchars($image['patient_number']) ?>
                        </h6>
                        <p class="text-muted small mb-2">
                            <i class="fas fa-microscope"></i> <?= htmlspecialchars($image['slide_code']) ?> 
                            | Field <?= $image['field_number'] ?>
                        </p>

                        <a href="label.php?id=<?= $image['image_id'] ?>" class="label-btn">
                            <i class="fas fa-tag"></i> Label This Image
                        </a>

                        <div class="image-meta">
                            <span>
                                <i class="fas fa-search-plus"></i> <?= htmlspecialchars($image['magnification']) ?>
                            </span>
                            <span>
                                <i class="fas fa-clock"></i> <?= timeAgo($image['uploaded_at']) ?>
                            </span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation">
            <ul class="pagination">
                <?php if ($page > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=1&patient=<?= urlencode($patient_filter) ?>&slide=<?= urlencode($slide_filter) ?>&quality=<?= urlencode($quality_filter) ?>">
                        <i class="fas fa-angle-double-left"></i>
                    </a>
                </li>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= ($page-1) ?>&patient=<?= urlencode($patient_filter) ?>&slide=<?= urlencode($slide_filter) ?>&quality=<?= urlencode($quality_filter) ?>">
                        Previous
                    </a>
                </li>
                <?php endif; ?>

                <?php 
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                for ($i = $start_page; $i <= $end_page; $i++): 
                ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>&patient=<?= urlencode($patient_filter) ?>&slide=<?= urlencode($slide_filter) ?>&quality=<?= urlencode($quality_filter) ?>">
                        <?= $i ?>
                    </a>
                </li>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= ($page+1) ?>&patient=<?= urlencode($patient_filter) ?>&slide=<?= urlencode($slide_filter) ?>&quality=<?= urlencode($quality_filter) ?>">
                        Next
                    </a>
                </li>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $total_pages ?>&patient=<?= urlencode($patient_filter) ?>&slide=<?= urlencode($slide_filter) ?>&quality=<?= urlencode($quality_filter) ?>">
                        <i class="fas fa-angle-double-right"></i>
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <div class="text-center text-muted">
                <small>
                    Showing images <?= (($page - 1) * $per_page) + 1 ?> 
                    to <?= min($page * $per_page, $total_records) ?> 
                    of <?= number_format($total_records) ?>
                </small>
            </div>
        </nav>
        <?php endif; ?>
    <?php endif; ?>

</div>

<?php require_once '../../includes/footer.php'; ?>