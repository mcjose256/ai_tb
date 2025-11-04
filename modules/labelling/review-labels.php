<?php
/**
 * TB AI Platform - Review Labels
 * Admin interface for approving/rejecting submitted labels
 * 
 * Features:
 * - Queue of pending labels
 * - Side-by-side image and label comparison
 * - Approve or reject with feedback
 * - Batch operations
 * - Review statistics
 * 
 * Permission: Admin and Microscopist only
 */

$pageTitle = "Review Labels";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission (admin or microscopist can review)
if (!hasPermission('labelling', 'adjudicate')) {
    $_SESSION['error'] = "You don't have permission to review labels.";
    header("Location: ../dashboard/");
    exit;
}

$user_id = $_SESSION['user_id'];

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $label_id = intval($_POST['label_id']);
    $action = sanitize($_POST['action']); // 'approve' or 'reject'
    $review_notes = sanitize($_POST['review_notes'] ?? '');
    
    $conn->begin_transaction();
    
    try {
        if ($action === 'approve') {
            $stmt = $conn->prepare("
                UPDATE labels
                SET verification_status = 'approved',
                    verified_by = ?,
                    verified_at = CURRENT_TIMESTAMP
                WHERE label_id = ? AND verification_status = 'pending'
            ");
            $stmt->bind_param("ii", $user_id, $label_id);
            $stmt->execute();
            
            $_SESSION['success'] = "Label approved successfully!";
            
        } elseif ($action === 'reject') {
            if (empty($review_notes)) {
                throw new Exception("Please provide feedback when rejecting a label.");
            }
            
            $stmt = $conn->prepare("
                UPDATE labels
                SET verification_status = 'rejected',
                    verified_by = ?,
                    verified_at = CURRENT_TIMESTAMP,
                    labeling_notes = CONCAT(COALESCE(labeling_notes, ''), '\n\n[REVIEWER FEEDBACK]: ', ?)
                WHERE label_id = ? AND verification_status = 'pending'
            ");
            $stmt->bind_param("isi", $user_id, $review_notes, $label_id);
            $stmt->execute();
            
            $_SESSION['success'] = "Label rejected with feedback.";
        }
        
        $conn->commit();
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error: " . $e->getMessage();
    }
    
    header("Location: review-labels.php");
    exit;
}

// Pagination
$records_per_page = 10;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $records_per_page;

// Get total pending labels
$count_stmt = $conn->prepare("
    SELECT COUNT(*) as total
    FROM labels
    WHERE verification_status = 'pending'
");
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Get pending labels
$stmt = $conn->prepare("
    SELECT 
        l.label_id,
        l.image_id,
        l.label,
        l.grade,
        l.image_quality,
        l.labeling_confidence,
        l.bacilli_count,
        l.verification_status,
        l.labeled_at,
        l.labeling_notes,
        l.labeled_by,
        i.filepath,
        i.field_number,
        s.slide_code,
        s.sample_type,
        p.patient_number,
        u.username as labeler_username,
        u.full_name as labeler_name
    FROM labels l
    JOIN images i ON l.image_id = i.image_id
    JOIN slides s ON i.slide_id = s.slide_id
    JOIN patients p ON s.patient_id = p.patient_id
    JOIN users u ON l.labeled_by = u.user_id
    WHERE l.verification_status = 'pending'
    ORDER BY l.labeled_at ASC
    LIMIT ? OFFSET ?
");
$stmt->bind_param("ii", $records_per_page, $offset);
$stmt->execute();
$pending_labels = $stmt->get_result();

// Get review statistics
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_pending,
        SUM(CASE WHEN verified_by = ? THEN 1 ELSE 0 END) as reviewed_by_me,
        SUM(CASE WHEN verification_status = 'approved' AND verified_by = ? THEN 1 ELSE 0 END) as approved_by_me,
        SUM(CASE WHEN verification_status = 'rejected' AND verified_by = ? THEN 1 ELSE 0 END) as rejected_by_me
    FROM labels
    WHERE verification_status IN ('pending', 'approved', 'rejected')
");
$stats_stmt->bind_param("iii", $user_id, $user_id, $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

require_once '../../includes/header.php';
?>

<style>
.stats-card {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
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
    font-size: 32px;
    font-weight: bold;
}

.stat-box p {
    margin: 5px 0 0 0;
    font-size: 14px;
    opacity: 0.9;
}

.review-card {
    border: 2px solid #ffc107;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
    background: #fffbf0;
}

.image-preview {
    width: 100%;
    max-height: 400px;
    object-fit: contain;
    border-radius: 8px;
    border: 2px solid #dee2e6;
    cursor: pointer;
}

.label-summary {
    background: white;
    border-radius: 8px;
    padding: 15px;
}

.label-item {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #f0f0f0;
}

.label-item:last-child {
    border-bottom: none;
}

.label-badge-positive {
    background: #dc3545;
    color: white;
    padding: 5px 12px;
    border-radius: 4px;
    font-weight: 600;
}

.label-badge-negative {
    background: #28a745;
    color: white;
    padding: 5px 12px;
    border-radius: 4px;
    font-weight: 600;
}

.review-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.review-actions textarea {
    flex: 1;
    resize: none;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
}

.empty-state i {
    font-size: 64px;
    color: #dee2e6;
    margin-bottom: 20px;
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
    background: #f093fb;
    color: white;
    border-color: #f093fb;
}

.pagination a.active {
    background: #f093fb;
    color: white;
    border-color: #f093fb;
}
</style>

<div class="container-fluid">
    
    <!-- Statistics Card -->
    <div class="stats-card">
        <h4><i class="fas fa-user-check"></i> Review Statistics</h4>
        <div class="row mt-3">
            <div class="col-md-3">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['total_pending']); ?></h3>
                    <p>Pending Review</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['reviewed_by_me']); ?></h3>
                    <p>Reviewed by Me</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['approved_by_me']); ?></h3>
                    <p>Approved by Me</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h3><?php echo number_format($stats['rejected_by_me']); ?></h3>
                    <p>Rejected by Me</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Page Header -->
    <div class="card mb-3">
        <div class="card-header bg-warning">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h5 class="mb-0"><i class="fas fa-clipboard-check"></i> Review Pending Labels</h5>
                </div>
                <div class="col-md-6 text-right">
                    <a href="gallery.php" class="btn btn-success btn-sm">
                        <i class="fas fa-images"></i> View Approved Gallery
                    </a>
                    <a href="../dashboard/" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Labels -->
    <?php if ($pending_labels->num_rows > 0): ?>
        <?php while ($label = $pending_labels->fetch_assoc()): ?>
            <div class="review-card">
                <div class="row">
                    
                    <!-- Image Preview -->
                    <div class="col-md-6">
                        <h6 class="text-muted mb-2">
                            <i class="fas fa-microscope"></i> 
                            <?php echo htmlspecialchars($label['patient_number']); ?> - 
                            <?php echo htmlspecialchars($label['slide_code']); ?> 
                            (Field <?php echo $label['field_number']; ?>)
                        </h6>
                        <img src="<?php echo htmlspecialchars($label['image_path']); ?>" 
                             class="image-preview" 
                             alt="Slide Image"
                             onclick="window.open('<?php echo htmlspecialchars($label['image_path']); ?>', '_blank')"
                             title="Click to view full size">
                    </div>

                    <!-- Label Details -->
                    <div class="col-md-6">
                        <div class="label-summary">
                            <h5 class="mb-3">Label Details</h5>
                            
                            <div class="label-item">
                                <strong>Labeled By:</strong>
                                <span><?php echo htmlspecialchars($label['labeler_name'] ?? $label['labeler_username']); ?></span>
                            </div>
                            
                            <div class="label-item">
                                <strong>Labeled On:</strong>
                                <span><?php echo date('M d, Y H:i', strtotime($label['labeled_at'])); ?></span>
                            </div>
                            
                            <div class="label-item">
                                <strong>AFB Detection:</strong>
                                <span class="label-badge-<?php echo $label['label']; ?>">
                                    <?php echo strtoupper($label['label']); ?>
                                </span>
                            </div>
                            
                            <?php if ($label['label'] == 'positive'): ?>
                                <div class="label-item">
                                    <strong>AFB Grade:</strong>
                                    <span class="badge badge-danger"><?php echo htmlspecialchars($label['grade']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($label['bacilli_count']): ?>
                                <div class="label-item">
                                    <strong>Bacilli Count:</strong>
                                    <span><?php echo number_format($label['bacilli_count']); ?></span>
                                </div>
                            <?php endif; ?>
                            
                            <div class="label-item">
                                <strong>Image Quality:</strong>
                                <span class="badge badge-info"><?php echo ucfirst($label['image_quality']); ?></span>
                            </div>
                            
                            <div class="label-item">
                                <strong>Confidence:</strong>
                                <span class="badge badge-secondary"><?php echo ucfirst($label['labeling_confidence']); ?></span>
                            </div>
                            
                            <?php if ($label['labeling_notes']): ?>
                                <div class="label-item">
                                    <strong>Notes:</strong>
                                    <span><?php echo nl2br(htmlspecialchars($label['labeling_notes'])); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Review Actions -->
                        <form method="POST" class="review-actions" onsubmit="return confirmAction(event);">
                            <input type="hidden" name="label_id" value="<?php echo $label['label_id']; ?>">
                            
                            <textarea name="review_notes" 
                                      class="form-control" 
                                      rows="2" 
                                      placeholder="Add feedback (required for rejection)..."></textarea>
                            
                            <button type="submit" 
                                    name="action" 
                                    value="approve" 
                                    class="btn btn-success"
                                    title="Approve this label">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            
                            <button type="submit" 
                                    name="action" 
                                    value="reject" 
                                    class="btn btn-danger"
                                    title="Reject and request revision">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </form>
                    </div>

                </div>
            </div>
        <?php endwhile; ?>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>

                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                    <a href="?page=<?php echo $i; ?>" class="<?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state">
                    <i class="fas fa-check-circle"></i>
                    <h4>No Pending Labels</h4>
                    <p class="text-muted">All labels have been reviewed. Great work!</p>
                    <a href="gallery.php" class="btn btn-success">
                        <i class="fas fa-images"></i> View Approved Gallery
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
function confirmAction(event) {
    const action = event.submitter.value;
    const notes = event.target.querySelector('textarea[name="review_notes"]').value.trim();
    
    if (action === 'reject' && notes === '') {
        alert('Please provide feedback when rejecting a label.');
        return false;
    }
    
    if (action === 'approve') {
        return confirm('Are you sure you want to APPROVE this label?');
    }
    
    if (action === 'reject') {
        return confirm('Are you sure you want to REJECT this label? The labeler will receive your feedback.');
    }
    
    return true;
}
</script>

<?php require_once '../../includes/footer.php'; ?>