<?php
/**
 * TB AI Platform - My Labels
 * View and manage user's own labels with proper image display
 */

$pageTitle = "My Labels";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$user_id = $_SESSION['user_id'];

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Filters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$label_filter = isset($_GET['label']) ? sanitize($_GET['label']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build WHERE clause
$where_conditions = ["l.labeled_by = ?"];
$params = [$user_id];
$types = "i";

if ($status_filter && in_array($status_filter, ['pending', 'needs_review', 'approved', 'rejected'])) {
    $where_conditions[] = "l.verification_status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($label_filter && in_array($label_filter, ['positive', 'negative'])) {
    $where_conditions[] = "l.label = ?";
    $params[] = $label_filter;
    $types .= "s";
}

if ($search) {
    $where_conditions[] = "(p.patient_number LIKE ? OR s.slide_code LIKE ? OR s.lab_number LIKE ?)";
    $search_param = "%{$search}%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$where_clause = implode(" AND ", $where_conditions);

// Count total records
$count_sql = "
    SELECT COUNT(*) as total
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    WHERE {$where_clause}
";

$stmt = $conn->prepare($count_sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$count_result = $stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total_records / $per_page);

// Get labels
$sql = "
    SELECT 
        l.label_id,
        l.image_id,
        l.label,
        l.grade,
        l.image_quality,
        l.bacilli_count,
        l.labeling_confidence,
        l.labeling_notes,
        l.verification_status,
        l.labeled_at,
        l.verified_at,
        l.verified_by,
        i.filename,
        i.filepath,
        i.thumbnail_path,
        i.field_number,
        i.magnification,
        i.overall_quality,
        s.slide_id,
        s.slide_code,
        s.lab_number,
        s.smear_grade,
        p.patient_id,
        p.patient_number,
        u.username as verified_by_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    LEFT JOIN users u ON l.verified_by = u.user_id
    WHERE {$where_clause}
    ORDER BY l.labeled_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$params[] = $per_page;
$params[] = $offset;
$types .= "ii";

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$labels = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get statistics
$stats_sql = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN verification_status = 'needs_review' THEN 1 ELSE 0 END) as needs_review,
        SUM(CASE WHEN verification_status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN verification_status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN label = 'positive' THEN 1 ELSE 0 END) as positive,
        SUM(CASE WHEN label = 'negative' THEN 1 ELSE 0 END) as negative
    FROM labels
    WHERE labeled_by = ?
";

$stmt = $conn->prepare($stats_sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

require_once '../../includes/header.php';
?>

<style>
.stat-card {
    border-radius: 10px;
    padding: 20px;
    color: white;
    text-align: center;
    margin-bottom: 20px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}

.stat-number {
    font-size: 2.5rem;
    font-weight: bold;
    margin-bottom: 5px;
}

.stat-label {
    font-size: 0.9rem;
    opacity: 0.9;
}

.img-thumbnail {
    border: 2px solid #ddd;
    transition: all 0.3s ease;
}

.img-thumbnail:hover {
    transform: scale(1.05);
    border-color: #007bff;
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

.table td {
    vertical-align: middle;
}

.badge {
    font-size: 0.85rem;
    padding: 5px 10px;
}

.btn-group-sm .btn {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

/* Image Modal Styles */
.modal-body img {
    max-width: 100%;
    max-height: 70vh;
    object-fit: contain;
}

/* Loading placeholder for images */
.img-loading {
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: loading 1.5s infinite;
}

@keyframes loading {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
}

/* No image placeholder */
.img-placeholder {
    background: #f8f9fa;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #6c757d;
    font-size: 1.5rem;
}
</style>

<div class="container-fluid mt-4">
    
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="fas fa-tags"></i> My Labels</h2>
            <p class="text-muted">Review and manage labels you've created</p>
        </div>
        <a href="label.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> New Label
        </a>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="form-row align-items-end">
                
                <div class="col-md-2">
                    <label>Status:</label>
                    <select name="status" class="form-control form-control-sm">
                        <option value="">All Statuses</option>
                        <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>
                            Pending
                        </option>
                        <option value="needs_review" <?php echo $status_filter === 'needs_review' ? 'selected' : ''; ?>>
                            Needs Review
                        </option>
                        <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>
                            Approved
                        </option>
                        <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>
                            Rejected
                        </option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label>Label:</label>
                    <select name="label" class="form-control form-control-sm">
                        <option value="">All Labels</option>
                        <option value="positive" <?php echo $label_filter === 'positive' ? 'selected' : ''; ?>>
                            Positive
                        </option>
                        <option value="negative" <?php echo $label_filter === 'negative' ? 'selected' : ''; ?>>
                            Negative
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label>Search:</label>
                    <input type="text" 
                           name="search" 
                           class="form-control form-control-sm" 
                           placeholder="Patient/Slide number..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm btn-block">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                </div>
                
                <div class="col-md-2">
                    <a href="my-labels.php" class="btn btn-secondary btn-sm btn-block">
                        <i class="fas fa-times"></i> Clear
                    </a>
                </div>

            </form>
        </div>
    </div>

    <!-- Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card bg-primary">
                <div class="stat-number"><?php echo number_format($stats['total']); ?></div>
                <div class="stat-label">Total Labels</div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card bg-warning">
                <div class="stat-number"><?php echo number_format($stats['needs_review']); ?></div>
                <div class="stat-label">Needs Review</div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card bg-success">
                <div class="stat-number"><?php echo number_format($stats['approved']); ?></div>
                <div class="stat-label">Approved</div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="stat-card bg-danger">
                <div class="stat-number"><?php echo number_format($stats['positive']); ?></div>
                <div class="stat-label">AFB Positive</div>
            </div>
        </div>
    </div>

    <!-- Labels Table -->
    <div class="card">
        <div class="card-body">
            
            <?php if (empty($labels)): ?>
                <div class="alert alert-info text-center py-5">
                    <i class="fas fa-info-circle fa-3x mb-3"></i>
                    <h5>No labels found</h5>
                    <p>You haven't created any labels yet or no labels match your filters.</p>
                    <a href="label.php" class="btn btn-primary mt-3">
                        <i class="fas fa-plus"></i> Start Labeling
                    </a>
                </div>
            <?php else: ?>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="thead-light">
                            <tr>
                                <th width="80">Preview</th>
                                <th>Patient</th>
                                <th>Slide</th>
                                <th>Field</th>
                                <th>Label</th>
                                <th>Grade</th>
                                <th>Quality</th>
                                <th>Confidence</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th width="120">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($labels as $label): ?>
                            <tr>
                                <td>
                                    <?php 
                                    // Build the correct image path
                                    // Option 1: If filepath is relative from web root
                                    $img_path = '../../' . ltrim($label['filepath'], '/');
                                    
                                    // Option 2: If you have a specific uploads directory
                                    // $img_path = '../../uploads/images/' . basename($label['filepath']);
                                    
                                    // Use thumbnail if available, otherwise use main image
                                    if (!empty($label['thumbnail_path'])) {
                                        $img_src = '../../' . ltrim($label['thumbnail_path'], '/');
                                    } else {
                                        $img_src = $img_path;
                                    }
                                    ?>
                                    
                                    <?php if (file_exists($img_src) || filter_var($img_src, FILTER_VALIDATE_URL)): ?>
                                        <img src="<?php echo htmlspecialchars($img_src); ?>" 
                                             alt="Field <?php echo $label['field_number']; ?>"
                                             class="img-thumbnail"
                                             style="width: 60px; height: 60px; object-fit: cover; cursor: pointer;"
                                             onclick="showImageModal('<?php echo htmlspecialchars($img_path); ?>', '<?php echo htmlspecialchars($label['patient_number']); ?>', '<?php echo htmlspecialchars($label['slide_code']); ?>', <?php echo $label['field_number']; ?>)"
                                             onerror="this.onerror=null; this.src='../../assets/images/no-image.png'; this.classList.add('img-placeholder');">
                                    <?php else: ?>
                                        <div class="img-thumbnail img-placeholder" 
                                             style="width: 60px; height: 60px;"
                                             title="Image not found: <?php echo htmlspecialchars($label['filepath']); ?>">
                                            <i class="fas fa-image"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <strong><?php echo htmlspecialchars($label['patient_number']); ?></strong>
                                </td>
                                
                                <td>
                                    <?php echo htmlspecialchars($label['slide_code']); ?>
                                    <?php if ($label['lab_number']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($label['lab_number']); ?></small>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <span class="badge badge-secondary">
                                        Field <?php echo $label['field_number']; ?>
                                    </span>
                                </td>
                                
                                <td>
                                    <span class="badge badge-<?php echo $label['label'] == 'positive' ? 'danger' : 'success'; ?> badge-lg">
                                        <i class="fas fa-<?php echo $label['label'] == 'positive' ? 'plus-circle' : 'minus-circle'; ?>"></i>
                                        <?php echo strtoupper($label['label']); ?>
                                    </span>
                                </td>
                                
                                <td>
                                    <?php if ($label['label'] == 'positive' && $label['grade']): ?>
                                        <span class="badge badge-danger"><?php echo $label['grade']; ?></span>
                                        <?php if ($label['bacilli_count']): ?>
                                            <br><small class="text-muted">(<?php echo $label['bacilli_count']; ?> AFB)</small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if ($label['image_quality']): ?>
                                        <?php 
                                        $quality_class = [
                                            'good' => 'success',
                                            'fair' => 'warning',
                                            'poor' => 'danger'
                                        ][$label['image_quality']] ?? 'secondary';
                                        ?>
                                        <span class="badge badge-<?php echo $quality_class; ?>">
                                            <?php echo ucfirst($label['image_quality']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if ($label['labeling_confidence']): ?>
                                        <?php 
                                        $conf_class = [
                                            'high' => 'success',
                                            'medium' => 'warning',
                                            'low' => 'danger'
                                        ][$label['labeling_confidence']] ?? 'secondary';
                                        ?>
                                        <span class="badge badge-<?php echo $conf_class; ?>">
                                            <i class="fas fa-<?php echo $label['labeling_confidence'] == 'high' ? 'check' : 'exclamation'; ?>-circle"></i>
                                            <?php echo ucfirst($label['labeling_confidence']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php
                                    $status_badges = [
                                        'pending' => ['class' => 'secondary', 'icon' => 'clock'],
                                        'needs_review' => ['class' => 'warning', 'icon' => 'hourglass-half'],
                                        'approved' => ['class' => 'success', 'icon' => 'check-circle'],
                                        'rejected' => ['class' => 'danger', 'icon' => 'times-circle']
                                    ];
                                    $status = $status_badges[$label['verification_status']] ?? ['class' => 'secondary', 'icon' => 'question'];
                                    ?>
                                    <span class="badge badge-<?php echo $status['class']; ?>">
                                        <i class="fas fa-<?php echo $status['icon']; ?>"></i>
                                        <?php echo ucfirst(str_replace('_', ' ', $label['verification_status'])); ?>
                                    </span>
                                    
                                    <?php if ($label['verified_at']): ?>
                                        <br><small class="text-muted">
                                            <?php echo htmlspecialchars($label['verified_by_name']); ?>
                                            <br><?php echo date('M d, H:i', strtotime($label['verified_at'])); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                
                                <td>
                                    <small>
                                        <?php echo date('M d, Y', strtotime($label['labeled_at'])); ?>
                                        <br>
                                        <span class="text-muted"><?php echo date('H:i', strtotime($label['labeled_at'])); ?></span>
                                    </small>
                                </td>
                                
                                <td>
                                    <div class="btn-group-vertical btn-group-sm" role="group">
                                        
                                        <a href="label.php?image_id=<?php echo $label['image_id']; ?>" 
                                           class="btn btn-primary btn-sm" 
                                           title="View Details">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        
                                        <?php if ($label['verification_status'] == 'pending'): ?>
                                            <a href="edit-label.php?id=<?php echo $label['label_id']; ?>" 
                                               class="btn btn-info btn-sm" 
                                               title="Edit Label">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if (in_array($label['verification_status'], ['needs_review', 'rejected'])): ?>
                                            <a href="delete-label.php?id=<?php echo $label['label_id']; ?>" 
                                               class="btn btn-danger btn-sm" 
                                               title="Delete Label">
                                                <i class="fas fa-trash"></i> Delete
                                            </a>
                                        <?php endif; ?>
                                        
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation" class="mt-4">
                    <ul class="pagination justify-content-center">
                        
                        <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=1&status=<?php echo urlencode($status_filter); ?>&label=<?php echo urlencode($label_filter); ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo ($page-1); ?>&status=<?php echo urlencode($status_filter); ?>&label=<?php echo urlencode($label_filter); ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-angle-left"></i> Previous
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        if ($start_page > 1): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        
                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo urlencode($status_filter); ?>&label=<?php echo urlencode($label_filter); ?>&search=<?php echo urlencode($search); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                        <?php endfor; ?>
                        
                        <?php if ($end_page < $total_pages): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        
                        <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo ($page+1); ?>&status=<?php echo urlencode($status_filter); ?>&label=<?php echo urlencode($label_filter); ?>&search=<?php echo urlencode($search); ?>">
                                Next <i class="fas fa-angle-right"></i>
                            </a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $total_pages; ?>&status=<?php echo urlencode($status_filter); ?>&label=<?php echo urlencode($label_filter); ?>&search=<?php echo urlencode($search); ?>">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                    </ul>
                    
                    <div class="text-center text-muted">
                        <small>
                            Showing <?php echo (($page - 1) * $per_page) + 1; ?> 
                            to <?php echo min($page * $per_page, $total_records); ?> 
                            of <?php echo number_format($total_records); ?> labels
                        </small>
                    </div>
                </nav>
                <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>

</div>

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="imageModalLabel">
                    <i class="fas fa-microscope"></i> Image Preview
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center p-0" style="background: #000;">
                <div id="imageInfo" class="bg-dark text-white p-2 small"></div>
                <img id="modalImage" src="" alt="Full Image" style="max-width: 100%; max-height: 75vh; object-fit: contain;">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function showImageModal(imagePath, patientNumber, slideCode, fieldNumber) {
    // Set image
    document.getElementById('modalImage').src = imagePath;
    
    // Set info
    document.getElementById('imageInfo').innerHTML = `
        <strong>Patient:</strong> ${patientNumber} | 
        <strong>Slide:</strong> ${slideCode} | 
        <strong>Field:</strong> ${fieldNumber}
    `;
    
    // Show modal
    $('#imageModal').modal('show');
}

// Handle image load errors
document.addEventListener('DOMContentLoaded', function() {
    const images = document.querySelectorAll('.img-thumbnail');
    images.forEach(img => {
        if (!img.complete || img.naturalHeight === 0) {
            img.classList.add('img-loading');
        }
        
        img.addEventListener('load', function() {
            this.classList.remove('img-loading');
        });
    });
});
</script>

<?php 
$conn->close();
require_once '../../includes/footer.php'; 
?>