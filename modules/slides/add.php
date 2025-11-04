<?php
/**
 * Add New TB Slide - TB AI Validation Study
 * Register archived ZN-stained sputum slides
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "Add New TB Slide";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$error = '';
$success = '';

// Get preselected patient if coming from patient view
$preselected_patient_id = intval(get('patient_id', 0));

// Fetch active patients for dropdown
$patients = $conn->query("SELECT patient_id, patient_number, first_name, surname, age, hiv_status 
                          FROM patients 
                          WHERE is_active = 1 
                          ORDER BY first_name");

// Auto-generate values
$current_date = date('Y-m-d');
$auto_created_by = getCurrentUserName();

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
    $technician_notes = sanitize(post('technician_notes'));
    $status = 'pending';
    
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
    } else {
        // Auto-generate slide code: MRRH-TB-2025-0001
        $year = date('Y');
        $result = $conn->query("SELECT MAX(slide_id) as max_id FROM slides");
        $row = $result->fetch_assoc();
        $next_id = ($row['max_id'] ?? 0) + 1;
        
        $slide_code = 'MRRH-TB-' . $year . '-' . str_pad($next_id, 4, '0', STR_PAD_LEFT);
        
        // Check if slide_code already exists
        $check = $conn->prepare("SELECT slide_id FROM slides WHERE slide_code = ?");
        $check->bind_param("s", $slide_code);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $slide_code = 'MRRH-TB-' . date('YmdHis') . '-' . $next_id;
        }
        $check->close();
        
        // Insert slide
        $stmt = $conn->prepare("INSERT INTO slides (
            patient_id, slide_code, lab_number, collection_date, staining_date,
            sample_type, sample_quality, staining_method, staining_quality,
            technician_notes, status, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $created_by = getCurrentUserId();
        
        $stmt->bind_param("issssssssssi",
            $patient_id, $slide_code, $lab_number, $collection_date, $staining_date,
            $sample_type, $sample_quality, $staining_method, $staining_quality,
            $technician_notes, $status, $created_by
        );
        
        if ($stmt->execute()) {
            $slide_id = $conn->insert_id;
            
            logActivity($conn, 'create_slide', 'slide', $slide_id, null, [
                'slide_code' => $slide_code,
                'patient_id' => $patient_id,
                'sample_type' => $sample_type
            ]);
            
            $success = "TB Slide added successfully!<br><strong>Slide Code: {$slide_code}</strong>";
            header("refresh:2;url=view.php?id={$slide_id}");
        } else {
            $error = "Error adding slide: " . $conn->error;
        }
        
        $stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<style>
.auto-field {
    background-color: #f7fafc;
    cursor: not-allowed;
}
.patient-info-badge {
    display: inline-block;
    padding: 0.25rem 0.5rem;
    font-size: 0.8rem;
    border-radius: 4px;
    margin-left: 0.5rem;
}
</style>

<div class="container">
    <div class="form-container" style="max-width: 900px;">
        <div class="form-header">
            <h2>Add New TB Slide</h2>
            <p>Register archived ZN-stained sputum slide for TB AI validation study</p>
            <div style="background: #FFF4E6; border-left: 4px solid #F59E0B; padding: 1rem; margin-top: 1rem; border-radius: 4px;">
                <strong>📋 Study Protocol:</strong>
                <ul style="margin: 0.5rem 0 0 1.5rem; color: #92400E;">
                    <li>Record archived slides from 2024-2025</li>
                    <li>Minimum sample quality: "Good"</li>
                    <li>Ziehl-Neelsen staining required</li>
                    <li>Target: 600 slides (512 for analysis)</li>
                </ul>
            </div>
        </div>
        
        <?php if (!empty($error)): ?>
            <?php echo showError($error); ?>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <?php echo showSuccess($success); ?>
        <?php endif; ?>
        
        <form method="POST" action="">
            <!-- Patient Selection -->
            <div class="form-section">
                <h3 class="form-section-title">Patient Information</h3>
                
                <div class="form-group">
                    <label>Select TB Patient <span class="required">*</span></label>
                    <select name="patient_id" class="form-control" required id="patientSelect">
                        <option value="">-- Select Patient --</option>
                        <?php if ($patients && $patients->num_rows > 0): ?>
                            <?php while ($patient = $patients->fetch_assoc()): ?>
                                <option value="<?php echo $patient['patient_id']; ?>" 
                                    data-age="<?php echo $patient['age']; ?>"
                                    data-hiv="<?php echo $patient['hiv_status']; ?>"
                                    <?php echo ($preselected_patient_id == $patient['patient_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']); ?>
                                    (<?php echo htmlspecialchars($patient['patient_number']); ?>)
                                    - Age: <?php echo $patient['age']; ?>
                                    - HIV: <?php echo ucfirst($patient['hiv_status']); ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                    <div id="patientInfo" style="margin-top: 0.5rem; display: none;"></div>
                </div>
            </div>
            
            <!-- Slide Identification -->
            <div class="form-section">
                <h3 class="form-section-title">Slide Identification</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Lab Number</label>
                        <input type="text" 
                               name="lab_number" 
                               class="form-control"
                               placeholder="Original lab tracking number"
                               value="<?php echo htmlspecialchars(post('lab_number')); ?>">
                        <span class="help-text">Optional: Original laboratory tracking number</span>
                    </div>
                    
                    <div class="form-group">
                        <label style="color: #718096;">Slide Code (Auto-generated)</label>
                        <input type="text" 
                               class="form-control auto-field" 
                               value="MRRH-TB-<?php echo date('Y'); ?>-####"
                               readonly>
                        <span class="help-text" style="color: #718096; font-style: italic;">
                            🔒 Will be generated automatically
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Collection & Staining Details -->
            <div class="form-section">
                <h3 class="form-section-title">Collection & Staining Details</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Collection Date <span class="required">*</span></label>
                        <input type="date" 
                               name="collection_date" 
                               class="form-control" 
                               required
                               max="<?php echo date('Y-m-d'); ?>"
                               min="2024-01-01"
                               value="<?php echo htmlspecialchars(post('collection_date', $current_date)); ?>">
                        <span class="help-text">Study period: 2024-2025</span>
                    </div>
                    
                    <div class="form-group">
                        <label>Staining Date</label>
                        <input type="date" 
                               name="staining_date" 
                               class="form-control"
                               max="<?php echo date('Y-m-d'); ?>"
                               value="<?php echo htmlspecialchars(post('staining_date')); ?>">
                        <span class="help-text">Optional: ZN staining date</span>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Sample Type <span class="required">*</span></label>
                        <select name="sample_type" class="form-control" required>
                            <option value="">Select Sample Type</option>
                            <option value="sputum" <?php echo post('sample_type') === 'sputum' ? 'selected' : ''; ?>>Sputum</option>
                            <option value="induced_sputum" <?php echo post('sample_type') === 'induced_sputum' ? 'selected' : ''; ?>>Induced Sputum</option>
                            <option value="gastric_aspirate" <?php echo post('sample_type') === 'gastric_aspirate' ? 'selected' : ''; ?>>Gastric Aspirate</option>
                            <option value="other" <?php echo post('sample_type') === 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Sample Quality <span class="required">*</span></label>
                        <select name="sample_quality" class="form-control" required>
                            <option value="">Assess Quality</option>
                            <option value="excellent" <?php echo post('sample_quality') === 'excellent' ? 'selected' : ''; ?>>Excellent</option>
                            <option value="good" <?php echo post('sample_quality') === 'good' ? 'selected' : ''; ?>>Good</option>
                            <option value="fair" <?php echo post('sample_quality') === 'fair' ? 'selected' : ''; ?>>Fair</option>
                            <option value="poor" <?php echo post('sample_quality') === 'poor' ? 'selected' : ''; ?>>Poor (Exclude from study)</option>
                        </select>
                        <span class="help-text">⚠️ "Poor" samples will be excluded from AI analysis</span>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Staining Method <span class="required">*</span></label>
                        <select name="staining_method" class="form-control" required>
                            <option value="">Select Method</option>
                            <option value="ziehl_neelsen" <?php echo post('staining_method', 'ziehl_neelsen') === 'ziehl_neelsen' ? 'selected' : ''; ?>>Ziehl-Neelsen (ZN)</option>
                            <option value="auramine" <?php echo post('staining_method') === 'auramine' ? 'selected' : ''; ?>>Auramine</option>
                            <option value="other" <?php echo post('staining_method') === 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                        <span class="help-text">Study requires Ziehl-Neelsen staining</span>
                    </div>
                    
                    <div class="form-group">
                        <label>Staining Quality</label>
                        <select name="staining_quality" class="form-control">
                            <option value="">Assess Staining Quality</option>
                            <option value="excellent" <?php echo post('staining_quality') === 'excellent' ? 'selected' : ''; ?>>Excellent</option>
                            <option value="good" <?php echo post('staining_quality') === 'good' ? 'selected' : ''; ?>>Good</option>
                            <option value="fair" <?php echo post('staining_quality') === 'fair' ? 'selected' : ''; ?>>Fair</option>
                            <option value="poor" <?php echo post('staining_quality') === 'poor' ? 'selected' : ''; ?>>Poor</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <!-- Technical Notes -->
            <div class="form-section">
                <h3 class="form-section-title">Technical Notes</h3>
                
                <div class="form-group">
                    <label>Technician Notes</label>
                    <textarea name="technician_notes" 
                              class="form-control" 
                              rows="4"
                              placeholder="Any observations about sample collection, preparation, staining, or quality..."><?php echo htmlspecialchars(post('technician_notes')); ?></textarea>
                    <span class="help-text">Optional: Technical observations and comments</span>
                </div>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    💾 Add TB Slide
                </button>
                <button type="reset" class="btn btn-secondary">
                    🔄 Reset Form
                </button>
                <a href="list.php" class="btn btn-outline">
                    ✖️ Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Show patient info when selected
    const patientSelect = document.getElementById('patientSelect');
    const patientInfo = document.getElementById('patientInfo');
    
    if (patientSelect) {
        patientSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption.value) {
                const age = selectedOption.getAttribute('data-age');
                const hiv = selectedOption.getAttribute('data-hiv');
                
                let ageClass = age >= 15 ? 'badge-success' : 'badge-danger';
                let hivClass = hiv === 'positive' ? 'badge-danger' : (hiv === 'negative' ? 'badge-success' : 'badge-warning');
                
                patientInfo.innerHTML = `
                    <div style="padding: 0.75rem; background: #f7fafc; border-radius: 4px; border-left: 4px solid #667eea;">
                        <strong>Selected Patient:</strong>
                        <span class="badge ${ageClass}" style="margin-left: 0.5rem;">Age: ${age} years</span>
                        <span class="badge ${hivClass}" style="margin-left: 0.5rem;">HIV: ${hiv.toUpperCase()}</span>
                        ${age < 15 ? '<br><span style="color: #DC2626; font-size: 0.85rem;">⚠️ Warning: Patient below study age (< 15 years)</span>' : ''}
                    </div>
                `;
                patientInfo.style.display = 'block';
            } else {
                patientInfo.style.display = 'none';
            }
        });
        
        // Trigger on page load if patient is preselected
        if (patientSelect.value) {
            patientSelect.dispatchEvent(new Event('change'));
        }
    }
    
    // Sample quality warning
    const qualitySelect = document.querySelector('select[name="sample_quality"]');
    if (qualitySelect) {
        qualitySelect.addEventListener('change', function() {
            if (this.value === 'poor') {
                alert('⚠️ Warning: Samples with "Poor" quality will be excluded from the AI validation study.');
            }
        });
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>