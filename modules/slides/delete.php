<?php
/**
 * Delete/Archive TB Slide - TB AI Validation Study
 * Soft delete slide record (mark as inactive or delete)
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('slides', 'delete');

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    $_SESSION['error_message'] = "Invalid slide ID.";
    redirect('list.php');
}

// Fetch slide info for confirmation and audit
$stmt = $conn->prepare("SELECT slide_code, slide_id FROM slides WHERE slide_id = ?");
$stmt->bind_param("i", $slide_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Slide not found.";
    redirect('list.php');
}

$slide = $result->fetch_assoc();
$stmt->close();

// Check if slide has related data
$has_images = $conn->query("SELECT COUNT(*) as cnt FROM images WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;
$has_microscopy = $conn->query("SELECT COUNT(*) as cnt FROM microscopy_results WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;
$has_ai = $conn->query("SELECT COUNT(*) as cnt FROM ai_results WHERE slide_id = $slide_id")->fetch_assoc()['cnt'] > 0;

// If confirmation is requested
if (isPost() && post('confirm') == 'yes') {
    $delete_type = post('delete_type', 'soft'); // soft or hard
    
    try {
        $conn->begin_transaction();
        
        if ($delete_type == 'hard') {
            // Hard delete - remove all related data first (cascade)
            
            // Delete AI results
            $conn->query("DELETE FROM ai_results WHERE slide_id = $slide_id");
            
            // Delete microscopy results
            $conn->query("DELETE FROM microscopy_results WHERE slide_id = $slide_id");
            
            // Delete adjudication results
            $conn->query("DELETE FROM adjudication_results WHERE slide_id = $slide_id");
            
            // Delete images
            $conn->query("DELETE FROM images WHERE slide_id = $slide_id");
            
            // Delete slide
            $stmt = $conn->prepare("DELETE FROM slides WHERE slide_id = ?");
            $stmt->bind_param("i", $slide_id);
            $stmt->execute();
            
            $message = "Slide {$slide['slide_code']} and all related data have been permanently deleted.";
            
        } else {
            // Soft delete - mark as excluded from study
            $stmt = $conn->prepare("UPDATE slides 
                                   SET status = 'excluded', 
                                       exclusion_reason = 'Deleted by user',
                                       updated_at = NOW() 
                                   WHERE slide_id = ?");
            $stmt->bind_param("i", $slide_id);
            $stmt->execute();
            
            $message = "Slide {$slide['slide_code']} has been archived (excluded from study).";
        }
        
        // Log activity
        logActivity($conn, 'delete_slide', 'slides', $slide_id, $slide, null);
        
        $conn->commit();
        
        $_SESSION['success_message'] = $message;
        redirect('list.php');
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error deleting slide: " . $e->getMessage();
        redirect('list.php');
    }
}

include '../../includes/header.php';
include '../../includes/navigation.php';
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-exclamation-triangle"></i> 
                        Confirm Slide Deletion
                    </h5>
                </div>
                <div class="card-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Warning:</strong> You are about to delete or archive this slide.
                    </div>

                    <h6>Slide Information:</h6>
                    <table class="table table-sm table-borderless mb-3">
                        <tr>
                            <th width="30%">Slide Code:</th>
                            <td><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></td>
                        </tr>
                    </table>

                    <?php if ($has_images || $has_microscopy || $has_ai): ?>
                        <div class="alert alert-info">
                            <h6 class="alert-heading">
                                <i class="fas fa-info-circle"></i> Related Data Found
                            </h6>
                            <p class="mb-0">This slide has the following related data:</p>
                            <ul class="mb-0 mt-2">
                                <?php if ($has_images): ?>
                                    <li>
                                        <i class="fas fa-image"></i> Digitized images
                                    </li>
                                <?php endif; ?>
                                <?php if ($has_microscopy): ?>
                                    <li>
                                        <i class="fas fa-microscope"></i> Microscopy results
                                    </li>
                                <?php endif; ?>
                                <?php if ($has_ai): ?>
                                    <li>
                                        <i class="fas fa-robot"></i> AI analysis results
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="confirm" value="yes">
                        
                        <div class="mb-3">
                            <label class="form-label">
                                <strong>Deletion Type:</strong>
                            </label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="delete_type" 
                                       id="soft_delete" value="soft" checked>
                                <label class="form-check-label" for="soft_delete">
                                    <strong>Archive (Recommended)</strong>
                                    <br>
                                    <small class="text-muted">
                                        Mark slide as "excluded from study". Data is preserved but slide won't appear in analysis. Can be reversed later.
                                    </small>
                                </label>
                            </div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="radio" name="delete_type" 
                                       id="hard_delete" value="hard">
                                <label class="form-check-label" for="hard_delete">
                                    <strong class="text-danger">Permanent Delete</strong>
                                    <br>
                                    <small class="text-muted">
                                        Permanently remove slide and ALL related data (images, microscopy results, AI results). 
                                        <strong class="text-danger">This action cannot be undone!</strong>
                                    </small>
                                </label>
                            </div>
                        </div>

                        <div class="alert alert-danger" id="hardDeleteWarning" style="display: none;">
                            <i class="fas fa-skull-crossbones"></i>
                            <strong>PERMANENT DELETION:</strong> 
                            All data associated with this slide will be permanently deleted and cannot be recovered!
                        </div>

                        <hr>

                        <div class="d-flex justify-content-between">
                            <a href="list.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-danger" id="deleteButton">
                                <i class="fas fa-trash"></i> <span id="deleteButtonText">Archive Slide</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const softDeleteRadio = document.getElementById('soft_delete');
    const hardDeleteRadio = document.getElementById('hard_delete');
    const hardDeleteWarning = document.getElementById('hardDeleteWarning');
    const deleteButton = document.getElementById('deleteButton');
    const deleteButtonText = document.getElementById('deleteButtonText');
    const deleteForm = document.getElementById('deleteForm');

    function updateUI() {
        if (hardDeleteRadio.checked) {
            hardDeleteWarning.style.display = 'block';
            deleteButton.classList.remove('btn-danger');
            deleteButton.classList.add('btn-danger');
            deleteButtonText.textContent = 'Permanently Delete';
        } else {
            hardDeleteWarning.style.display = 'none';
            deleteButton.classList.remove('btn-danger');
            deleteButton.classList.add('btn-warning');
            deleteButtonText.textContent = 'Archive Slide';
        }
    }

    softDeleteRadio.addEventListener('change', updateUI);
    hardDeleteRadio.addEventListener('change', updateUI);

    deleteForm.addEventListener('submit', function(e) {
        if (hardDeleteRadio.checked) {
            const confirmed = confirm(
                'PERMANENT DELETION WARNING!\n\n' +
                'Are you absolutely sure you want to permanently delete this slide and ALL related data?\n\n' +
                'This action CANNOT be undone!'
            );
            if (!confirmed) {
                e.preventDefault();
                return false;
            }
        } else {
            const confirmed = confirm(
                'Archive this slide?\n\n' +
                'The slide will be excluded from the study but data will be preserved.'
            );
            if (!confirmed) {
                e.preventDefault();
                return false;
            }
        }
    });

    updateUI();
});
</script>

<?php include '../../includes/footer.php'; ?>