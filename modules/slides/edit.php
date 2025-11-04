<?php
/**
 * Edit TB Slide - TB AI Validation Study
 * Update slide information and metadata
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "Edit TB Slide";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('slides', 'update');

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    redirect('list.php');
}

$error = '';
$success = '';

// Fetch existing slide data with patient info
$sql = "SELECT 
            s.*,
            p.patient_number,
            p.first_name,
            p.surname,
            p.age,
            p.sex,
            p.hiv_status,
            CONCAT(p.first_name, ' ', p.surname) as patient_name
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        WHERE s.slide_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $slide_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = "Slide not found.";
    redirect('list.php');
}

$slide = $result->fetch_assoc();
$old_data = $slide; // Keep original data for audit

// Fetch all active patients for dropdown (in case they need to change patient)
$patients = $conn->query("SELECT patient_id, patient_number, first_name, surname, age, hiv_status 
                          FROM patients 
                          WHERE is_active = 1 
                          ORDER BY first_name");

// Process form submission
if (isPost()) {
    $patient_id = intval(post('patient_id'));
    $lab_number = sanitize(post('lab_number'));
    $collection_date = post('collection_date');
    $staining_date = post('staining_date');
    $sample_type = post('sample_type');
    $sample_quality = post('sample_quality');
    $staining_method = post('staining_method');
    $staining_quality = post('staining_quality');
    $smear_grade = post('smear_grade');
    $bacilli_count = post('bacilli_count') ? intval(post('bacilli_count')) : null;
    $status = post('status');
    $exclusion_reason = sanitize(post('exclusion_reason'));
    $technician_notes = sanitize(post('technician_notes'));
    $notes = sanitize(post('notes'));
    
    // Validation
    if (empty($patient_id)) {
        $error = 'Please select a patient';
    } elseif (empty($collection_date)) {
        $error = 'Collection date is required';
    } elseif (empty($sample_type)) {
        $error = 'Sample type is required';
    } elseif (empty($sample_quality)) {
        $error = 'Sample quality assessment is required';
    } elseif (empty($staining_method)) {
        $error = 'Staining method is required';
    } elseif (empty($status)) {
        $error = 'Status is required';
    } elseif ($status == 'excluded' && empty($exclusion_reason)) {
        $error = 'Exclusion reason is required when status is "excluded"';
    } else {
        // Update slide
        $update_sql = "UPDATE slides SET 
                        patient_id = ?,
                        lab_number = ?,
                        collection_date = ?,
                        staining_date = ?,
                        sample_type = ?,
                        sample_quality = ?,
                        staining_method = ?,
                        staining_quality = ?,
                        smear_grade = ?,
                        bacilli_count = ?,
                        status = ?,
                        exclusion_reason = ?,
                        technician_notes = ?,
                        notes = ?
                      WHERE slide_id = ?";
        
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param(
            "issssssssississi",
            $patient_id,
            $lab_number,
            $collection_date,
            $staining_date,
            $sample_type,
            $sample_quality,
            $staining_method,
            $staining_quality,
            $smear_grade,
            $bacilli_count,
            $status,
            $exclusion_reason,
            $technician_notes,
            $notes,
            $slide_id
        );
        
        if ($update_stmt->execute()) {
            // Fetch updated data for audit log
            $new_stmt = $conn->prepare("SELECT * FROM slides WHERE slide_id = ?");
            $new_stmt->bind_param("i", $slide_id);
            $new_stmt->execute();
            $new_data = $new_stmt->get_result()->fetch_assoc();
            
            // Log activity
            logActivity($conn, 'update_slide', 'slides', $slide_id, $old_data, $new_data);
            
            $_SESSION['success_message'] = "Slide {$slide['slide_code']} updated successfully.";
            redirect("view.php?id=$slide_id");
        } else {
            $error = "Error updating slide: " . $conn->error;
        }
    }
}

include '../../includes/header.php';
include '../../includes/navigation.php';
?>

<div class="container-fluid mt-4">
    <div class="row mb-3">
        <div class="col-md-8">
            <h2><i class="fas fa-edit"></i> Edit Slide: <?= htmlspecialchars($slide['slide_code']) ?></h2>
            <p class="text-muted">Update slide information and metadata</p>
        </div>
        <div class="col-md-4 text-end">
            <a href="view.php?id=<?= $slide_id ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to View
            </a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <form method="POST" id="editSlideForm">
        <div class="row">
            <!-- Left Column -->
            <div class="col-md-6">
                <!-- Patient Selection -->
                <div class="card mb-3">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-user"></i> Patient Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Patient <span class="text-danger">*</span></label>
                            <select name="patient_id" id="patient_id" class="form-select" required>
                                <option value="">Select Patient</option>
                                <?php while ($patient = $patients->fetch_assoc()): ?>
                                    <option value="<?= $patient['patient_id'] ?>" 
                                            <?= $patient['patient_id'] == $slide['patient_id'] ? 'selected' : '' ?>
                                            data-age="<?= $patient['age'] ?>"
                                            data-hiv="<?= $patient['hiv_status'] ?>">
                                        <?= htmlspecialchars($patient['patient_number']) ?> - 
                                        <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']) ?>
                                        (<?= $patient['age'] ?>y, HIV: <?= ucfirst($patient['hiv_status']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="text-muted">
                                <strong>Current:</strong> <?= htmlspecialchars($slide['patient_name']) ?> 
                                (<?= $slide['age'] ?>y, <?= ucfirst($slide['sex']) ?>, 
                                HIV: <?= ucfirst($slide['hiv_status']) ?>)
                            </small>
                        </div>
                    </div>
                </div>

                <!-- Sample Information -->
                <div class="card mb-3">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-vial"></i> Sample Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Slide Code</label>
                            <input type="text" class="form-control" 
                                   value="<?= htmlspecialchars($slide['slide_code']) ?>" 
                                   readonly disabled>
                            <small class="text-muted">Slide code cannot be changed</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Lab Number (Optional)</label>
                            <input type="text" name="lab_number" class="form-control" 
                                   value="<?= htmlspecialchars($slide['lab_number'] ?? '') ?>"
                                   placeholder="e.g., LAB-2025-0001">
                            <small class="text-muted">Original laboratory tracking number</small>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Collection Date <span class="text-danger">*</span></label>
                                <input type="date" name="collection_date" class="form-control" 
                                       value="<?= $slide['collection_date'] ?>"
                                       min="2024-01-01" max="2025-12-31" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Staining Date</label>
                                <input type="date" name="staining_date" class="form-control" 
                                       value="<?= $slide['staining_date'] ?? '' ?>"
                                       min="2024-01-01" max="2025-12-31">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Sample Type <span class="text-danger">*</span></label>
                            <select name="sample_type" class="form-select" required>
                                <option value="">Select Sample Type</option>
                                <option value="sputum" <?= $slide['sample_type'] == 'sputum' ? 'selected' : '' ?>>
                                    Sputum (Spontaneous)
                                </option>
                                <option value="induced_sputum" <?= $slide['sample_type'] == 'induced_sputum' ? 'selected' : '' ?>>
                                    Induced Sputum
                                </option>
                                <option value="gastric_aspirate" <?= $slide['sample_type'] == 'gastric_aspirate' ? 'selected' : '' ?>>
                                    Gastric Aspirate
                                </option>
                                <option value="other" <?= $slide['sample_type'] == 'other' ? 'selected' : '' ?>>
                                    Other
                                </option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Sample Quality <span class="text-danger">*</span></label>
                            <select name="sample_quality" id="sample_quality" class="form-select" required>
                                <option value="">Select Quality</option>
                                <option value="excellent" <?= $slide['sample_quality'] == 'excellent' ? 'selected' : '' ?>>
                                    Excellent
                                </option>
                                <option value="good" <?= $slide['sample_quality'] == 'good' ? 'selected' : '' ?>>
                                    Good
                                </option>
                                <option value="fair" <?= $slide['sample_quality'] == 'fair' ? 'selected' : '' ?>>
                                    Fair
                                </option>
                                <option value="poor" <?= $slide['sample_quality'] == 'poor' ? 'selected' : '' ?>>
                                    Poor (May require exclusion)
                                </option>
                            </select>
                            <div id="qualityWarning" class="alert alert-warning mt-2" style="display: none;">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>Study Criteria:</strong> Poor quality samples may need to be excluded from analysis.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column -->
            <div class="col-md-6">
                <!-- Staining Information -->
                <div class="card mb-3">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-flask"></i> Staining Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Staining Method <span class="text-danger">*</span></label>
                            <select name="staining_method" class="form-select" required>
                                <option value="">Select Method</option>
                                <option value="ziehl_neelsen" <?= $slide['staining_method'] == 'ziehl_neelsen' ? 'selected' : '' ?>>
                                    Ziehl-Neelsen (ZN) - Study Standard
                                </option>
                                <option value="auramine" <?= $slide['staining_method'] == 'auramine' ? 'selected' : '' ?>>
                                    Auramine-Rhodamine
                                </option>
                                <option value="other" <?= $slide['staining_method'] == 'other' ? 'selected' : '' ?>>
                                    Other
                                </option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Staining Quality</label>
                            <select name="staining_quality" class="form-select">
                                <option value="">Not Assessed</option>
                                <option value="excellent" <?= $slide['staining_quality'] == 'excellent' ? 'selected' : '' ?>>
                                    Excellent
                                </option>
                                <option value="good" <?= $slide['staining_quality'] == 'good' ? 'selected' : '' ?>>
                                    Good
                                </option>
                                <option value="fair" <?= $slide['staining_quality'] == 'fair' ? 'selected' : '' ?>>
                                    Fair
                                </option>
                                <option value="poor" <?= $slide['staining_quality'] == 'poor' ? 'selected' : '' ?>>
                                    Poor
                                </option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Technician Notes</label>
                            <textarea name="technician_notes" class="form-control" rows="3"
                                      placeholder="Any technical observations during staining..."><?= htmlspecialchars($slide['technician_notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Microscopy Results -->
                <div class="card mb-3">
                    <div class="card-header bg-warning">
                        <h5 class="mb-0"><i class="fas fa-microscope"></i> Microscopy Results (Optional)</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Smear Grade (IUATLD/WHO)</label>
                            <select name="smear_grade" id="smear_grade" class="form-select">
                                <option value="">Not Graded Yet</option>
                                <option value="negative" <?= $slide['smear_grade'] == 'negative' ? 'selected' : '' ?>>
                                    Negative (0 AFB/100 fields)
                                </option>
                                <option value="scanty" <?= $slide['smear_grade'] == 'scanty' ? 'selected' : '' ?>>
                                    Scanty (1-9 AFB/100 fields)
                                </option>
                                <option value="1+" <?= $slide['smear_grade'] == '1+' ? 'selected' : '' ?>>
                                    1+ (10-99 AFB/100 fields)
                                </option>
                                <option value="2+" <?= $slide['smear_grade'] == '2+' ? 'selected' : '' ?>>
                                    2+ (1-10 AFB/field in 50 fields)
                                </option>
                                <option value="3+" <?= $slide['smear_grade'] == '3+' ? 'selected' : '' ?>>
                                    3+ (>10 AFB/field in 20 fields)
                                </option>
                            </select>
                        </div>

                        <div class="mb-3" id="bacilliCountDiv" style="display: <?= in_array($slide['smear_grade'], ['scanty', '1+', '2+', '3+']) ? 'block' : 'none' ?>;">
                            <label class="form-label">Bacilli Count (AFB)</label>
                            <input type="number" name="bacilli_count" id="bacilli_count" class="form-control" 
                                   value="<?= $slide['bacilli_count'] ?? '' ?>"
                                   min="0" placeholder="Total AFB counted">
                            <small class="text-muted">Total acid-fast bacilli observed</small>
                        </div>
                    </div>
                </div>

                <!-- Status and Exclusion -->
                <div class="card mb-3">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-tasks"></i> Status & Workflow</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Slide Status <span class="text-danger">*</span></label>
                            <select name="status" id="status" class="form-select" required>
                                <option value="pending" <?= $slide['status'] == 'pending' ? 'selected' : '' ?>>
                                    Pending
                                </option>
                                <option value="digitized" <?= $slide['status'] == 'digitized' ? 'selected' : '' ?>>
                                    Digitized
                                </option>
                                <option value="analyzed" <?= $slide['status'] == 'analyzed' ? 'selected' : '' ?>>
                                    AI Analyzed
                                </option>
                                <option value="reviewed" <?= $slide['status'] == 'reviewed' ? 'selected' : '' ?>>
                                    Reviewed
                                </option>
                                <option value="adjudicated" <?= $slide['status'] == 'adjudicated' ? 'selected' : '' ?>>
                                    Adjudicated
                                </option>
                                <option value="excluded" <?= $slide['status'] == 'excluded' ? 'selected' : '' ?>>
                                    Excluded from Study
                                </option>
                            </select>
                        </div>

                        <div class="mb-3" id="exclusionDiv" style="display: <?= $slide['status'] == 'excluded' ? 'block' : 'none' ?>;">
                            <label class="form-label">Exclusion Reason <span class="text-danger">*</span></label>
                            <textarea name="exclusion_reason" id="exclusion_reason" class="form-control" rows="2"
                                      placeholder="Why is this slide excluded from the study?"><?= htmlspecialchars($slide['exclusion_reason'] ?? '') ?></textarea>
                            <small class="text-muted">
                                Common reasons: poor quality, broken coverslip, faded staining, contamination
                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Additional Notes</label>
                            <textarea name="notes" class="form-control" rows="2"
                                      placeholder="Any other observations or comments..."><?= htmlspecialchars($slide['notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-save"></i> Update Slide
                        </button>
                        <a href="view.php?id=<?= $slide_id ?>" class="btn btn-secondary btn-lg">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Show/hide exclusion reason based on status
    const statusSelect = document.getElementById('status');
    const exclusionDiv = document.getElementById('exclusionDiv');
    const exclusionTextarea = document.getElementById('exclusion_reason');
    
    statusSelect.addEventListener('change', function() {
        if (this.value === 'excluded') {
            exclusionDiv.style.display = 'block';
            exclusionTextarea.required = true;
        } else {
            exclusionDiv.style.display = 'none';
            exclusionTextarea.required = false;
            exclusionTextarea.value = '';
        }
    });
    
    // Show/hide bacilli count based on smear grade
    const smearGradeSelect = document.getElementById('smear_grade');
    const bacilliCountDiv = document.getElementById('bacilliCountDiv');
    
    smearGradeSelect.addEventListener('change', function() {
        if (['scanty', '1+', '2+', '3+'].includes(this.value)) {
            bacilliCountDiv.style.display = 'block';
        } else {
            bacilliCountDiv.style.display = 'none';
            document.getElementById('bacilli_count').value = '';
        }
    });
    
    // Show warning for poor quality samples
    const qualitySelect = document.getElementById('sample_quality');
    const qualityWarning = document.getElementById('qualityWarning');
    
    qualitySelect.addEventListener('change', function() {
        if (this.value === 'poor') {
            qualityWarning.style.display = 'block';
        } else {
            qualityWarning.style.display = 'none';
        }
    });
    
    // Trigger on page load
    if (qualitySelect.value === 'poor') {
        qualityWarning.style.display = 'block';
    }
});
</script>

<?php include '../../includes/footer.php'; ?>