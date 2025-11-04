<?php
/**
 * List TB Slides - TB AI Validation Study
 * Browse and search archived ZN-stained sputum slides
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "TB Slide Registry";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Pagination settings
$records_per_page = 20;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

// Search and filter parameters with safe defaults
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sample_type_filter = isset($_GET['sample_type']) ? trim($_GET['sample_type']) : '';
$sample_quality_filter = isset($_GET['sample_quality']) ? trim($_GET['sample_quality']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

// Build WHERE clause (no is_active in slides table)
$where_clauses = ["1=1"];  // Always true condition
$params = [];
$types = '';

if (!empty($search)) {
    $search = sanitize($search);
    $where_clauses[] = "(s.slide_code LIKE ? OR s.lab_number LIKE ? OR 
                        p.patient_number LIKE ? OR p.first_name LIKE ? OR p.surname LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
    $types .= 'sssss';
}

if (!empty($sample_type_filter)) {
    $sample_type_filter = sanitize($sample_type_filter);
    $where_clauses[] = "s.sample_type = ?";
    $params[] = $sample_type_filter;
    $types .= 's';
}

if (!empty($sample_quality_filter)) {
    $sample_quality_filter = sanitize($sample_quality_filter);
    $where_clauses[] = "s.sample_quality = ?";
    $params[] = $sample_quality_filter;
    $types .= 's';
}

if (!empty($status_filter)) {
    $status_filter = sanitize($status_filter);
    $where_clauses[] = "s.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($date_from)) {
    $where_clauses[] = "s.collection_date >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $where_clauses[] = "s.collection_date <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$where_sql = implode(' AND ', $where_clauses);

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total 
              FROM slides s 
              LEFT JOIN patients p ON s.patient_id = p.patient_id 
              WHERE $where_sql";

try {
    $count_stmt = $conn->prepare($count_sql);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (Exception $e) {
    error_log("Error counting slides: " . $e->getMessage());
    $total_records = 0;
    $total_pages = 0;
}

// Fetch slides with patient info
$sql = "SELECT 
            s.slide_id,
            s.slide_code,
            s.lab_number,
            s.patient_id,
            s.collection_date,
            s.staining_date,
            s.sample_type,
            s.sample_quality,
            s.staining_method,
            s.smear_grade,
            s.status,
            s.created_at,
            p.patient_number,
            p.first_name,
            p.surname,
            p.age,
            p.sex,
            p.hiv_status,
            CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.surname, '')) as patient_name,
            (SELECT COUNT(*) FROM images WHERE slide_id = s.slide_id) as image_count,
            (SELECT COUNT(*) FROM microscopy_results WHERE slide_id = s.slide_id) as reading_count,
            (SELECT COUNT(*) FROM ai_results WHERE slide_id = s.slide_id) as ai_count
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        WHERE $where_sql
        ORDER BY s.created_at DESC
        LIMIT ? OFFSET ?";

try {
    $stmt = $conn->prepare($sql);
    $params[] = $records_per_page;
    $params[] = $offset;
    $types .= 'ii';
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $slides = $stmt->get_result();
} catch (Exception $e) {
    error_log("Error fetching slides: " . $e->getMessage());
    $slides = null;
}

include '../../includes/header.php';
include '../../includes/navigation.php';
?>

<div class="container-fluid mt-4">
    <div class="row mb-3">
        <div class="col-md-6">
            <h2><i class="fas fa-microscope"></i> TB Slide Registry</h2>
            <p class="text-muted">Study Period: 2024-2025 | Total Slides: <?= number_format($total_records) ?></p>
        </div>
        <div class="col-md-6 text-end">
            <?php if (hasPermission('slides', 'create')): ?>
                <a href="add.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Register New Slide
                </a>
            <?php endif; ?>
            <a href="export.php?<?= http_build_query($_GET) ?>" class="btn btn-success">
                <i class="fas fa-file-excel"></i> Export
            </a>
        </div>
    </div>

    <!-- Search and Filters -->
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" id="filterForm">
                <div class="row g-3">
                    <div class="col-md-3">
                        <input type="text" name="search" class="form-control" 
                               placeholder="Search slide, patient, lab #..." 
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    
                    <div class="col-md-2">
                        <select name="sample_type" class="form-select">
                            <option value="">All Sample Types</option>
                            <option value="sputum" <?= $sample_type_filter == 'sputum' ? 'selected' : '' ?>>
                                Sputum
                            </option>
                            <option value="induced_sputum" <?= $sample_type_filter == 'induced_sputum' ? 'selected' : '' ?>>
                                Induced Sputum
                            </option>
                            <option value="gastric_aspirate" <?= $sample_type_filter == 'gastric_aspirate' ? 'selected' : '' ?>>
                                Gastric Aspirate
                            </option>
                            <option value="other" <?= $sample_type_filter == 'other' ? 'selected' : '' ?>>
                                Other
                            </option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="sample_quality" class="form-select">
                            <option value="">All Qualities</option>
                            <option value="excellent" <?= $sample_quality_filter == 'excellent' ? 'selected' : '' ?>>
                                Excellent
                            </option>
                            <option value="good" <?= $sample_quality_filter == 'good' ? 'selected' : '' ?>>
                                Good
                            </option>
                            <option value="fair" <?= $sample_quality_filter == 'fair' ? 'selected' : '' ?>>
                                Fair
                            </option>
                            <option value="poor" <?= $sample_quality_filter == 'poor' ? 'selected' : '' ?>>
                                Poor
                            </option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>
                                Pending
                            </option>
                            <option value="digitized" <?= $status_filter == 'digitized' ? 'selected' : '' ?>>
                                Digitized
                            </option>
                            <option value="analyzed" <?= $status_filter == 'analyzed' ? 'selected' : '' ?>>
                                Analyzed
                            </option>
                            <option value="reviewed" <?= $status_filter == 'reviewed' ? 'selected' : '' ?>>
                                Reviewed
                            </option>
                            <option value="adjudicated" <?= $status_filter == 'adjudicated' ? 'selected' : '' ?>>
                                Adjudicated
                            </option>
                            <option value="excluded" <?= $status_filter == 'excluded' ? 'selected' : '' ?>>
                                Excluded
                            </option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <div class="input-group">
                            <input type="date" name="date_from" class="form-control" 
                                   value="<?= htmlspecialchars($date_from) ?>" 
                                   placeholder="From" min="2024-01-01" max="2025-12-31">
                            <span class="input-group-text">to</span>
                            <input type="date" name="date_to" class="form-control" 
                                   value="<?= htmlspecialchars($date_to) ?>" 
                                   placeholder="To" min="2024-01-01" max="2025-12-31">
                        </div>
                    </div>
                </div>

                <div class="row mt-2">
                    <div class="col-md-12">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="list.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                        
                        <!-- Study Progress Indicator -->
                        <div class="float-end">
                            <?php
                            $target = 512; // From proposal sample size
                            $progress = $total_records > 0 ? min(100, ($total_records / $target) * 100) : 0;
                            ?>
                            <small class="text-muted">
                                Study Progress: <?= $total_records ?>/512 slides 
                                <span class="badge bg-<?= $progress >= 100 ? 'success' : 'warning' ?>">
                                    <?= number_format($progress, 1) ?>%
                                </span>
                            </small>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Slides Table -->
    <?php if ($slides && $slides->num_rows > 0): ?>
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead class="table-light">
                            <tr>
                                <th>Slide Code</th>
                                <th>Patient</th>
                                <th>Lab #</th>
                                <th>Sample Type</th>
                                <th>Collection Date</th>
                                <th>Quality</th>
                                <th>Smear Grade</th>
                                <th>Status</th>
                                <th>Progress</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($slide = $slides->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($slide['slide_code'] ?? 'N/A') ?></strong>
                                    </td>
                                    <td>
                                        <?php if ($slide['patient_id']): ?>
                                            <a href="../patients/view.php?id=<?= $slide['patient_id'] ?>">
                                                <?= htmlspecialchars(trim($slide['patient_name']) ?: 'Unknown Patient') ?>
                                            </a>
                                            <br>
                                            <small class="text-muted">
                                                <?= $slide['age'] ?? 'N/A' ?>y, 
                                                <?= strtoupper($slide['sex'] ?? 'U') ?>
                                                <?php if (($slide['hiv_status'] ?? '') == 'positive'): ?>
                                                    <span class="badge bg-danger" style="font-size: 0.65rem;">HIV+</span>
                                                <?php endif; ?>
                                            </small>
                                        <?php else: ?>
                                            <span class="text-muted">No patient assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <small><?= htmlspecialchars($slide['lab_number'] ?? 'N/A') ?></small>
                                    </td>
                                    <td>
                                        <?php
                                        $sample_type = $slide['sample_type'] ?? 'other';
                                        $sample_icons = [
                                            'sputum' => 'fas fa-lungs',
                                            'induced_sputum' => 'fas fa-wind',
                                            'gastric_aspirate' => 'fas fa-stomach',
                                            'other' => 'fas fa-vial'
                                        ];
                                        $icon = $sample_icons[$sample_type] ?? 'fas fa-vial';
                                        ?>
                                        <i class="<?= $icon ?>"></i>
                                        <small><?= ucwords(str_replace('_', ' ', $sample_type)) ?></small>
                                    </td>
                                    <td>
                                        <small>
                                            <?php 
                                            if (!empty($slide['collection_date'])) {
                                                echo date('d M Y', strtotime($slide['collection_date']));
                                            } else {
                                                echo 'N/A';
                                            }
                                            ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php
                                        $quality = $slide['sample_quality'] ?? 'good';
                                        $quality_class = in_array($quality, ['excellent', 'good']) ? 'success' : 
                                                        ($quality == 'fair' ? 'warning' : 'danger');
                                        ?>
                                        <span class="badge bg-<?= $quality_class ?>">
                                            <?= ucfirst($quality) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($slide['smear_grade'])): ?>
                                            <?php
                                            $grade = $slide['smear_grade'];
                                            $grade_class = in_array($grade, ['3+', '2+', '1+']) ? 'danger' : 
                                                          ($grade == 'scanty' ? 'warning' : 'secondary');
                                            ?>
                                            <span class="badge bg-<?= $grade_class ?>">
                                                <?= htmlspecialchars($grade) ?>
                                            </span>
                                        <?php else: ?>
                                            <small class="text-muted">Not graded</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $status = $slide['status'] ?? 'pending';
                                        $status_colors = [
                                            'pending' => 'secondary',
                                            'digitized' => 'info',
                                            'analyzed' => 'primary',
                                            'reviewed' => 'warning',
                                            'adjudicated' => 'success',
                                            'excluded' => 'danger'
                                        ];
                                        $status_color = $status_colors[$status] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $status_color ?>">
                                            <?= ucfirst($status) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small>
                                            <?php
                                            $image_count = intval($slide['image_count'] ?? 0);
                                            $reading_count = intval($slide['reading_count'] ?? 0);
                                            $ai_count = intval($slide['ai_count'] ?? 0);
                                            ?>
                                            <i class="fas fa-image text-<?= $image_count > 0 ? 'success' : 'muted' ?>"></i> <?= $image_count ?>
                                            <i class="fas fa-microscope text-<?= $reading_count > 0 ? 'success' : 'muted' ?> ms-1"></i> <?= $reading_count ?>
                                            <i class="fas fa-robot text-<?= $ai_count > 0 ? 'success' : 'muted' ?> ms-1"></i> <?= $ai_count ?>
                                        </small>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="view.php?id=<?= $slide['slide_id'] ?>" 
                                               class="btn btn-outline-primary btn-sm" 
                                               title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            
                                            <?php if (hasPermission('slides', 'update')): ?>
                                                <a href="edit.php?id=<?= $slide['slide_id'] ?>" 
                                                   class="btn btn-outline-warning btn-sm" 
                                                   title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <?php if (hasPermission('slides', 'delete')): ?>
                                                <a href="delete.php?id=<?= $slide['slide_id'] ?>" 
                                                   class="btn btn-outline-danger btn-sm" 
                                                   title="Delete"
                                                   onclick="return confirm('Archive this slide?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <nav aria-label="Slide pagination" class="mt-3">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                Previous
                            </a>
                        </li>
                    <?php endif; ?>

                    <?php
                    $start = max(1, $page - 2);
                    $end = min($total_pages, $page + 2);
                    
                    for ($i = $start; $i <= $end; $i++):
                    ?>
                        <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                <?= $i ?>
                            </a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                Next
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>

    <?php elseif ($slides === null): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Database Error:</strong> Unable to retrieve slides. Please contact support.
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            No slides found matching your criteria. 
            <?php if (!empty($search) || !empty($sample_type_filter) || !empty($status_filter)): ?>
                <a href="list.php" class="alert-link">Clear filters</a> to see all slides.
            <?php else: ?>
                <a href="add.php" class="alert-link">Register the first slide</a> to get started.
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>