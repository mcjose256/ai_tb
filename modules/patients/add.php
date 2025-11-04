<?php
/**
 * Add New Patient - TB AI Validation Study
 * Patient registration form for TB sputum analysis
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 * Inclusion: Patients aged ≥15 years with TB investigation between 2024-2025
 */

$pageTitle = "Add New Patient";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require login to access this page
requireLogin();

// Initialize variables
$error = '';
$success = '';

// Process form submission
if (isPost()) {
    // Get form data
    $first_name = sanitize(post('first_name'));
    $surname = sanitize(post('surname'));
    $date_of_birth = post('date_of_birth');
    $sex = post('sex');
    $village = sanitize(post('village')) ?: '-';
    $sub_county = sanitize(post('sub_county')) ?: '-';
    $county = sanitize(post('county')) ?: '-';
    $district = sanitize(post('district'));
    $contact_number = sanitize(post('contact_number')) ?: '-';
    $next_of_kin_name = sanitize(post('next_of_kin_name')) ?: '-';
    $next_of_kin_relationship = sanitize(post('next_of_kin_relationship')) ?: '-';
    $next_of_kin_contact_number = sanitize(post('next_of_kin_contact_number')) ?: '-';
    $tribe = sanitize(post('tribe')) ?: '-';
    $race = sanitize(post('race')) ?: '-';
    $hospital = sanitize(post('hospital'));
    $unit = sanitize(post('unit')) ?: '-';
    $ward = sanitize(post('ward')) ?: '-';
    $ip_number = sanitize(post('ip_number'));
    $op_number = sanitize(post('op_number'));
    $hiv_status = sanitize(post('hiv_status'));

    // Calculate age from date of birth
    $age = 0;
    if (!empty($date_of_birth)) {
        $dob = new DateTime($date_of_birth);
        $today = new DateTime();
        $age = $today->diff($dob)->y;
    }

    // Validate required fields
    if (empty($first_name)) {
        $error = 'First name is required';
    } elseif (empty($surname)) {
        $error = 'Surname is required';
    } elseif (empty($date_of_birth)) {
        $error = 'Date of birth is required';
    } elseif ($age < 15) {
        $error = 'Patient must be at least 15 years old to participate in this TB study (Study inclusion criteria: aged ≥15 years)';
    } elseif ($age > 120) {
        $error = 'Invalid date of birth. Age must be between 15 and 120 years';
    } elseif (empty($sex)) {
        $error = 'Sex is required';
    } elseif (!in_array($sex, ['male', 'female'])) {
        $error = 'Invalid sex value. Must be male or female';
    } elseif (empty($district)) {
        $error = 'District is required';
    } elseif (empty($hospital)) {
        $error = 'Hospital is required';
    } elseif (empty($hiv_status)) {
        $error = 'HIV status is required (critical for TB risk assessment)';
    } else {
        // Validate phone numbers only if provided and not '-'
        if ($contact_number !== '-' && !isValidPhone($contact_number)) {
            $error = 'Invalid contact number format. Use +256XXXXXXXXX or 0XXXXXXXXX';
        } elseif ($next_of_kin_contact_number !== '-' && !isValidPhone($next_of_kin_contact_number)) {
            $error = 'Invalid next of kin contact number format';
        } else {
            // Auto-generate TB patient number
            $result = $conn->query("SELECT MAX(patient_id) as max_id FROM patients");
            $row = $result->fetch_assoc();
            $next_id = ($row['max_id'] ?? 0) + 1;

            // Format: TB-MRRH-2025-0001
            $year = date('Y');
            $patient_number = 'TB-MRRH-' . $year . '-' . str_pad($next_id, 4, '0', STR_PAD_LEFT);

            // Check if patient_number already exists
            $check = $conn->prepare("SELECT patient_id FROM patients WHERE patient_number = ?");
            $check->bind_param("s", $patient_number);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $patient_number = 'TB-MRRH-' . date('YmdHis') . '-' . $next_id;
            }
            $check->close();

            // Insert into database
            $stmt = $conn->prepare("INSERT INTO patients (
                patient_number, first_name, surname, age, date_of_birth, sex, hiv_status,
                village, sub_county, county, district, contact_number,
                next_of_kin_name, next_of_kin_relationship, next_of_kin_contact_number,
                tribe, race, hospital, unit, ward, ip_number, op_number, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $created_by = getCurrentUserId();

            $stmt->bind_param("ssssisssssssssssssssssi",
                $patient_number, $first_name, $surname, $age, $date_of_birth, $sex, $hiv_status,
                $village, $sub_county, $county, $district, $contact_number,
                $next_of_kin_name, $next_of_kin_relationship, $next_of_kin_contact_number,
                $tribe, $race, $hospital, $unit, $ward, $ip_number, $op_number, $created_by
            );

            if ($stmt->execute()) {
                $patient_id = $conn->insert_id;

                // Log activity
                logActivity($conn, 'create_patient', 'patient', $patient_id, null, [
                    'patient_number' => $patient_number,
                    'first_name' => $first_name,
                    'surname' => $surname,
                    'age' => $age,
                    'hiv_status' => $hiv_status,
                    'hospital' => $hospital
                ]);

                $success = "Patient added successfully to TB Study!<br><strong>Patient Number: {$patient_number}</strong><br>Patient ID: {$patient_id}<br>Age: {$age} years";

                // Redirect to patient list after 3 seconds
                header("refresh:3;url=list.php");
            } else {
                $error = "Error adding patient: " . $conn->error;
            }

            $stmt->close();
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="form-container" style="max-width: 900px;">
        <div class="form-header">
            <h2>Add New Patient - TB Study</h2>
            <p>Register a new patient for the TB AI Validation Study at MRRH. <strong>Study Inclusion: Patients aged ≥15 years who underwent TB investigations between 2024-2025.</strong></p>
            <div style="background: #FFF4E6; border-left: 4px solid #F59E0B; padding: 1rem; margin-top: 1rem; border-radius: 4px;">
                <strong>📋 Study Requirements:</strong>
                <ul style="margin: 0.5rem 0 0 1.5rem; color: #92400E;">
                    <li>Patient must be at least <strong>15 years old</strong></li>
                    <li>HIV status is <strong>required</strong> (critical for TB risk assessment)</li>
                    <li>Patient number will be auto-generated: TB-MRRH-YYYY-####</li>
                </ul>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <?php echo showError($error); ?>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <?php echo showSuccess($success); ?>
        <?php endif; ?>

        <form method="POST" action="" data-validate>
            <!-- Personal Information Section -->
            <div class="form-section">
                <h3 class="form-section-title">Personal Information</h3>

                <div class="form-row">
                    <div class="form-group">
                        <label>First Name <span class="required">*</span></label>
                        <input type="text" name="first_name" class="form-control" required
                               value="<?php echo htmlspecialchars(post('first_name')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Surname <span class="required">*</span></label>
                        <input type="text" name="surname" class="form-control" required
                               value="<?php echo htmlspecialchars(post('surname')); ?>">
                    </div>
                </div>

                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Date of Birth <span class="required">*</span></label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" required
                               max="<?php echo date('Y-m-d', strtotime('-15 years')); ?>"
                               value="<?php echo htmlspecialchars(post('date_of_birth')); ?>">
                        <span class="help-text">Patient must be at least 15 years old</span>
                    </div>

                    <div class="form-group">
                        <label>Age (Auto-calculated)</label>
                        <input type="number" id="age" class="form-control" readonly
                               style="background: #f7fafc; cursor: not-allowed;"
                               placeholder="Will be calculated">
                    </div>

                    <div class="form-group">
                        <label>Sex <span class="required">*</span></label>
                        <select name="sex" class="form-control" required>
                            <option value="">Select Sex</option>
                            <option value="male" <?php echo post('sex') === 'male' ? 'selected' : ''; ?>>Male</option>
                            <option value="female" <?php echo post('sex') === 'female' ? 'selected' : ''; ?>>Female</option>
                        </select>
                        <span class="help-text">TB affects both males and females</span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>HIV Status <span class="required">*</span></label>
                        <select name="hiv_status" class="form-control" required>
                            <option value="">Select HIV Status</option>
                            <option value="unknown" <?php echo post('hiv_status') === 'unknown' ? 'selected' : ''; ?>>Unknown</option>
                            <option value="negative" <?php echo post('hiv_status') === 'negative' ? 'selected' : ''; ?>>Negative</option>
                            <option value="positive" <?php echo post('hiv_status') === 'positive' ? 'selected' : ''; ?>>Positive</option>
                        </select>
                        <span class="help-text" style="color: #DC2626;">⚠️ Required: HIV status is critical for TB risk assessment and co-infection analysis</span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Tribe</label>
                        <input type="text" name="tribe" class="form-control"
                               value="<?php echo htmlspecialchars(post('tribe')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Race</label>
                        <input type="text" name="race" class="form-control"
                               value="<?php echo htmlspecialchars(post('race', 'African')); ?>">
                    </div>
                </div>
            </div>

            <!-- Location Section -->
            <div class="form-section">
                <h3 class="form-section-title">Location Information</h3>

                <div class="form-row">
                    <div class="form-group">
                        <label>Village</label>
                        <input type="text" name="village" class="form-control"
                               value="<?php echo htmlspecialchars(post('village')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Sub-County</label>
                        <input type="text" name="sub_county" class="form-control"
                               value="<?php echo htmlspecialchars(post('sub_county')); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>County</label>
                        <input type="text" name="county" class="form-control"
                               value="<?php echo htmlspecialchars(post('county')); ?>">
                    </div>

                    <div class="form-group">
                        <label>District <span class="required">*</span></label>
                        <input type="text" name="district" class="form-control" required
                               value="<?php echo htmlspecialchars(post('district', 'Mbarara')); ?>">
                    </div>
                </div>
            </div>

            <!-- Contact Information Section -->
            <div class="form-section">
                <h3 class="form-section-title">Contact Information</h3>

                <div class="form-group">
                    <label>Contact Number</label>
                    <input type="tel" name="contact_number" class="form-control"
                           placeholder="+256700123456 or 0700123456"
                           value="<?php echo htmlspecialchars(post('contact_number')); ?>">
                    <span class="help-text">Format: +256XXXXXXXXX or 0XXXXXXXXX (Optional)</span>
                </div>

                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Next of Kin Name</label>
                        <input type="text" name="next_of_kin_name" class="form-control"
                               value="<?php echo htmlspecialchars(post('next_of_kin_name')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Relationship</label>
                        <input type="text" name="next_of_kin_relationship" class="form-control"
                               placeholder="e.g., spouse, parent"
                               value="<?php echo htmlspecialchars(post('next_of_kin_relationship')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Next of Kin Contact</label>
                        <input type="tel" name="next_of_kin_contact_number" class="form-control"
                               placeholder="+256700123456"
                               value="<?php echo htmlspecialchars(post('next_of_kin_contact_number')); ?>">
                    </div>
                </div>
            </div>

            <!-- Hospital Information Section -->
            <div class="form-section">
                <h3 class="form-section-title">Hospital Information</h3>

                <div class="form-group">
                    <label>Hospital <span class="required">*</span></label>
                    <input type="text" name="hospital" class="form-control" required
                           value="<?php echo htmlspecialchars(post('hospital', 'Mbarara Regional Referral Hospital')); ?>">
                </div>

                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Unit</label>
                        <input type="text" name="unit" class="form-control"
                               value="<?php echo htmlspecialchars(post('unit', 'TB Clinic')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Ward</label>
                        <input type="text" name="ward" class="form-control"
                               value="<?php echo htmlspecialchars(post('ward')); ?>">
                    </div>

                    <div class="form-group">
                        <label>Patient Type</label>
                        <select class="form-control" id="patient_type">
                            <option value="">Select Type</option>
                            <option value="inpatient">Inpatient</option>
                            <option value="outpatient">Outpatient</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>IP Number (Optional)</label>
                        <input type="text" name="ip_number" class="form-control"
                               placeholder="Inpatient Number (if applicable)"
                               value="<?php echo htmlspecialchars(post('ip_number')); ?>">
                    </div>

                    <div class="form-group">
                        <label>OP Number (Optional)</label>
                        <input type="text" name="op_number" class="form-control"
                               placeholder="Outpatient Number (if applicable)"
                               value="<?php echo htmlspecialchars(post('op_number')); ?>">
                    </div>
                </div>
                <p class="help-text">📝 Note: IP and OP Numbers are optional. TB Patient Number (TB-MRRH-YYYY-####) will be auto-generated.</p>
            </div>

            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Add TB Patient</button>
                <button type="reset" class="btn btn-secondary">Reset Form</button>
                <a href="list.php" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<!-- JavaScript for Real-Time Age Calculation with 15+ Validation -->
<script>
document.getElementById('date_of_birth').addEventListener('change', function() {
    const dobInput = this.value;
    const ageInput = document.getElementById('age');
    const submitButton = document.querySelector('button[type="submit"]');
    
    if (dobInput) {
        const dob = new Date(dobInput);
        const today = new Date();
        let age = today.getFullYear() - dob.getFullYear();
        const monthDiff = today.getMonth() - dob.getMonth();
        
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
            age--;
        }
        
        ageInput.value = age >= 0 ? age : 0;
        
        // Validate minimum age of 15
        if (age < 15) {
            ageInput.style.borderColor = '#DC2626';
            ageInput.style.background = '#FEE2E2';
            submitButton.disabled = true;
            submitButton.style.opacity = '0.5';
            submitButton.style.cursor = 'not-allowed';
            
            // Show warning message
            let warningDiv = document.getElementById('age-warning');
            if (!warningDiv) {
                warningDiv = document.createElement('div');
                warningDiv.id = 'age-warning';
                warningDiv.style.cssText = 'background: #FEE2E2; border-left: 4px solid #DC2626; padding: 0.75rem; margin-top: 0.5rem; border-radius: 4px; color: #991B1B; font-size: 0.9rem;';
                warningDiv.innerHTML = '<strong>⚠️ Study Exclusion:</strong> Patient must be at least 15 years old to participate in this TB study.';
                ageInput.parentNode.appendChild(warningDiv);
            }
        } else {
            ageInput.style.borderColor = '#10B981';
            ageInput.style.background = '#ECFDF5';
            submitButton.disabled = false;
            submitButton.style.opacity = '1';
            submitButton.style.cursor = 'pointer';
            
            // Remove warning if exists
            const warningDiv = document.getElementById('age-warning');
            if (warningDiv) {
                warningDiv.remove();
            }
        }
    } else {
        ageInput.value = '';
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>