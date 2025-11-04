<?php
/**
 * Image Gallery - TB AI Validation Platform
 * Browse and manage digitized ZN-stained sputum slide images
 */

$pageTitle = "Image Gallery";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Get filter parameters
$filter_slide = intval($_GET['slide_id'] ?? 0);
$filter_status = sanitize($_GET['status'] ?? '');
$filter_quality = sanitize($_GET['quality'] ?? '');
$search = sanitize($_GET['search'] ?? '');

// Pagination
$page = intval($_GET['page'] ?? 1);
$per_page = 12;
$offset = ($page - 1) * $per_page;

// Build query with filters
$where_conditions = [];
$params = [];
$param_types = '';

if ($filter_slide > 0) {
    $where_conditions[] = "i.slide_id = ?";
    $params[] = $filter_slide;
    $param_types .= 'i';
}

if (!empty($filter_status)) {
    $where_conditions[] = "i.status = ?";
    $params[] = $filter_status;
    $param_types .= 's';
}

if (!empty($filter_quality)) {
    $where_conditions[] = "i.overall_quality = ?";
    $params[] = $filter_quality;
    $param_types .= 's';
}

if (!empty($search)) {
    $where_conditions[] = "(s.slide_code LIKE ? OR p.first_name LIKE ? OR p.surname LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= 'sss';
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Count total records
$count_query = "SELECT COUNT(*) as total FROM images i 
                LEFT JOIN slides s ON i.slide_id = s.slide_id
                LEFT JOIN patients p ON s.patient_id = p.patient_id
                {$where_clause}";

if (!empty($params)) {
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param($param_types, ...$params);
    $count_stmt->execute();
    $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
    $count_stmt->close();
} else {
    $total_records = $conn->query($count_query)->fetch_assoc()['total'];
}

$total_pages = ceil($total_records / $per_page);

// Fetch images
$query = "SELECT i.*, s.slide_code, s.staining_date,
          p.first_name, p.surname, p.patient_number,
          u.username as uploaded_by_name
          FROM images i
          LEFT JOIN slides s ON i.slide_id = s.slide_id
          LEFT JOIN patients p ON s.patient_id = p.patient_id
          LEFT JOIN users u ON i.uploaded_by = u.user_id
          {$where_clause}
          ORDER BY i.uploaded_at DESC
          LIMIT ? OFFSET ?";

$params[] = $per_page;
$params[] = $offset;
$param_types .= 'ii';

$stmt = $conn->prepare($query);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$images = $stmt->get_result();

// Get filter options
$slides = $conn->query("SELECT slide_id, slide_code FROM slides ORDER BY created_at DESC LIMIT 50");

// Get statistics
$stats = [
    'total' => $total_records,
    'uploaded' => $conn->query("SELECT COUNT(*) as cnt FROM images WHERE status = 'uploaded'")->fetch_assoc()['cnt'],
    'quality_checked' => $conn->query("SELECT COUNT(*) as cnt FROM images WHERE status = 'quality_checked'")->fetch_assoc()['cnt'],
    'ready_for_ai' => $conn->query("SELECT COUNT(*) as cnt FROM images WHERE status = 'ready_for_ai'")->fetch_assoc()['cnt']
];

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../dashboard/index.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Images</li>
        </ol>
    </nav>

    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-images"></i> Image Gallery</h2>
            <p class="text-muted">Browse and manage digitized ZN-stained sputum slide images</p>
        </div>
        <div class="col-md-4 text-end">
            <?php if (hasPermission('images', 'create')): ?>
            <a href="upload.php" class="btn btn-primary">
                <i class="fas fa-upload"></i> Upload Images
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h6 class="text-white-50">Total Images</h6>
                    <h2><?= number_format($stats['total']) ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-dark">
                <div class="card-body">
                    <h6>Uploaded</h6>
                    <h2><?= number_format($stats['uploaded']) ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <h6 class="text-white-50">Quality Checked</h6>
                    <h2><?= number_format($stats['quality_checked']) ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h6 class="text-white-50">Ready for AI</h6>
                    <h2><?= number_format($stats['ready_for_ai']) ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Slide code or patient..." 
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Slide</label>
                    <select name="slide_id" class="form-select">
                        <option value="">All Slides</option>
                        <?php while($slide = $slides->fetch_assoc()): ?>
                            <option value="<?= $slide['slide_id'] ?>" 
                                    <?= ($filter_slide == $slide['slide_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($slide['slide_code']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="uploaded" <?= ($filter_status == 'uploaded') ? 'selected' : '' ?>>Uploaded</option>
                        <option value="quality_checked" <?= ($filter_status == 'quality_checked') ? 'selected' : '' ?>>Quality Checked</option>
                        <option value="ready_for_ai" <?= ($filter_status == 'ready_for_ai') ? 'selected' : '' ?>>Ready for AI</option>
                        <option value="ai_analyzed" <?= ($filter_status == 'ai_analyzed') ? 'selected' : '' ?>>AI Analyzed</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Quality</label>
                    <select name="quality" class="form-select">
                        <option value="">All Quality</option>
                        <option value="excellent" <?= ($filter_quality == 'excellent') ? 'selected' : '' ?>>Excellent</option>
                        <option value="good" <?= ($filter_quality == 'good') ? 'selected' : '' ?>>Good</option>
                        <option value="acceptable" <?= ($filter_quality == 'acceptable') ? 'selected' : '' ?>>Acceptable</option>
                        <option value="poor" <?= ($filter_quality == 'poor') ? 'selected' : '' ?>>Poor</option>
                        <option value="reject" <?= ($filter_quality == 'reject') ? 'selected' : '' ?>>Reject</option>
                    </select>
                </div>
                
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                    <a href="list.php" class="btn btn-outline-secondary">
                        <i class="fas fa-redo"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Images Grid -->
    <?php if ($images->num_rows > 0): ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-4 mb-4">
            <?php while($image = $images->fetch_assoc()): ?>
                <div class="col">
                    <div class="card h-100 shadow-sm hover-shadow">
                        <!-- Image -->
                        <div class="position-relative" style="height: 250px; overflow: hidden;">
                            <a href="view.php?id=<?= $image['image_id'] ?>">
                                <img src="/AI_TB/<?= htmlspecialchars($image['thumbnail_path'] ?? $image['filepath']) ?>" 
                                     class="card-img-top" 
                                     style="height: 250px; object-fit: cover;"
                                     alt="<?= htmlspecialchars($image['filename']) ?>"
                                     onerror="this.src='/AI_TB/assets/images/placeholder.png'">
                            </a>
                            
                            <!-- Status Badge -->
                            <?php
                            $status_colors = [
                                'uploaded' => 'warning',
                                'quality_checked' => 'info',
                                'ready_for_ai' => 'success',
                                'ai_analyzed' => 'primary'
                            ];
                            $badge_color = $status_colors[$image['status']] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?= $badge_color ?> position-absolute top-0 end-0 m-2">
                                <?= ucfirst(str_replace('_', ' ', $image['status'])) ?>
                            </span>
                            
                            <!-- Quality Badge -->
                            <?php if (!empty($image['overall_quality'])): ?>
                            <?php
                            $quality_colors = [
                                'excellent' => 'success',
                                'good' => 'primary',
                                'acceptable' => 'info',
                                'poor' => 'warning',
                                'reject' => 'danger'
                            ];
                            $quality_color = $quality_colors[$image['overall_quality']] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?= $quality_color ?> position-absolute bottom-0 start-0 m-2">
                                <?= ucfirst($image['overall_quality']) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Card Body -->
                        <div class="card-body">
                            <h6 class="card-title">
                                <a href="view.php?id=<?= $image['image_id'] ?>" class="text-decoration-none">
                                    <?= htmlspecialchars($image['slide_code']) ?>
                                </a>
                            </h6>
                            
                            <div class="small text-muted mb-2">
                                <div><i class="fas fa-user"></i> <?= htmlspecialchars($image['first_name'] . ' ' . $image['surname']) ?></div>
                                <div><i class="fas fa-search-plus"></i> <?= htmlspecialchars($image['magnification']) ?></div>
                                <?php if ($image['field_number']): ?>
                                <div><i class="fas fa-hashtag"></i> Field <?= $image['field_number'] ?></div>
                                <?php endif; ?>
                                <div><i class="fas fa-calendar"></i> <?= date('M d, Y', strtotime($image['uploaded_at'])) ?></div>
                            </div>
                        </div>
                        
                        <!-- Card Footer -->
                        <div class="card-footer bg-transparent">
                            <div class="d-flex gap-2">
                                <a href="view.php?id=<?= $image['image_id'] ?>" class="btn btn-sm btn-primary flex-grow-1">
                                    <i class="fas fa-eye"></i> View
                                </a>
                                <!-- Add Labeling Button -->
        <?php if (hasPermission('labelling', 'create') && $image['status'] == 'ready_for_ai'): ?>
        <a href="../labelling/label.php?id=<?= $image['image_id'] ?>" 
           class="btn btn-sm btn-success"
           title="Label this image">
            <i class="fas fa-tag"></i> Label
        </a>
         <?php endif; ?>
                                <?php if (hasPermission('images', 'delete')): ?>
                                <a href="delete.php?id=<?= $image['image_id'] ?>" 
                                   class="btn btn-sm btn-outline-danger"
                                   onclick="return confirm('Delete this image?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <nav>
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= ($page - 1) ?>&<?= http_build_query(array_filter(['slide_id' => $filter_slide, 'status' => $filter_status, 'quality' => $filter_quality, 'search' => $search])) ?>">
                                Previous
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                        <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>&<?= http_build_query(array_filter(['slide_id' => $filter_slide, 'status' => $filter_status, 'quality' => $filter_quality, 'search' => $search])) ?>">
                                <?= $i ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= ($page + 1) ?>&<?= http_build_query(array_filter(['slide_id' => $filter_slide, 'status' => $filter_status, 'quality' => $filter_quality, 'search' => $search])) ?>">
                                Next
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="card text-center py-5">
            <div class="card-body">
                <i class="fas fa-images fa-4x text-muted mb-3"></i>
                <h4>No Images Found</h4>
                <p class="text-muted">No images match your filter criteria.</p>
                <?php if (hasPermission('images', 'create')): ?>
                <a href="upload.php" class="btn btn-primary">
                    <i class="fas fa-upload"></i> Upload First Image
                </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.hover-shadow {
    transition: all 0.3s ease;
}

.hover-shadow:hover {
    transform: translateY(-5px);
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
}

.card-img-top {
    transition: transform 0.3s ease;
}

.card:hover .card-img-top {
    transform: scale(1.05);
}
</style>

<?php require_once '../../includes/footer.php'; ?>