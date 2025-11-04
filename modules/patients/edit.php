<?php
/**
 * Edit Patient
 * Update patient information
 */

$pageTitle = "Edit Patient";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require login
requireLogin();

// Get patient ID
$patient_id = intval(get('id'));

if (empty($patient_id)) {
    redirect('list.php');
}

// Fetch patient data
$stmt = $conn->prepare("SELECT * FROM patients WHERE patient_id = ? AND is_active = 1");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    redirect('list.php');
}

$patient = $result->fetch_assoc();
$stmt->close();

// Initialize variables
$error = '';
$success = '';

// Process form submission
if (isPost()) {
    // Get form data
    $first_name = sanitize(post('first_name'));
    $surname = sanitize(post('surname'));
    $date_of_birth = post('date_of_birth');
    $age = intval(post('age'));
    $sex = post('sex');
    $village = sanitize(post('village'));
    $sub_county = sanitize(post('sub_county'));
    $county = sanitize(post('county'));
    $district = sanitize(post('district'));
    $contact_number = sanitize(post('contact_number'));
    $next_of_kin_name = sanitize(post('next_of_kin_name'));
    $next_of_kin_relationship = sanitize(post('next_of_kin_relationship'));
    $next_of_kin_contact_number = sanitize(post('next_of_kin_contact_number'));
    $tribe = sanitize(post('tribe'));
    $race = sanitize(post('race'));
    $hospital = sanitize(post('hospital'));
    $unit = sanitize(post('unit'));
    $ward = sanitize(post('ward'));
    $ip_number = sanitize(post('ip_number'));
    $op_number = sanitize(post('op_number'));
    $hiv_status = sanitize(post('hiv_status'));
    
    // Validate required fields
    if (empty($first_name)) {
        $error = 'First name is required';
    } elseif (empty($surname)) {
        $error = 'Surname is required';
    } elseif (empty($date_of_birth)) {
        $error = 'Date of birth is required';
    } elseif (empty($contact_number)) {
        $error = 'Contact number is required';
    } elseif (empty($ip_number) && empty($op_number)) {
        $error = 'Either IP number or OP number is required';
    } else {
        // Validate phone numbers
        if (!isValidPhone($contact_number)) {
            $error = 'Invalid contact number format';
        } elseif (!empty($next_of_kin_contact_number) && !isValidPhone($next_of_kin_contact_number)) {
            $error = 'Invalid next of kin contact number format';
        } else {
            // Store old values for audit log
            $old_values = $patient;
            
            // Update database
            $stmt = $conn->prepare("UPDATE patients SET 
               first_name = ?, surname = ?, age = ?, date_of_birth = ?, sex = ?, hiv_status = ?,
        village = ?, sub_county = ?, county = ?, district = ?, contact_number = ?,
        next_of_kin_name = ?, next_of_kin_relationship = ?, next_of_kin_contact_number = ?,
        tribe = ?, race = ?, hospital = ?, unit = ?, ward = ?,
        ip_number = ?, op_number = ?
        WHERE patient_id = ?");
            
            $stmt->bind_param("ssissssssssssssssssssi",
        $first_name, $surname, $age, $date_of_birth, $sex, $hiv_status,
        $village, $sub_county, $county, $district, $contact_number,
        $next_of_kin_name, $next_of_kin_relationship, $next_of_kin_contact_number,
        $tribe, $race, $hospital, $unit, $ward,
        $ip_number, $op_number, $patient_id
    );
            
            if ($stmt->execute()) {
                // Log activity
                logActivity($conn, 'update_patient', 'patient', $patient_id, $old_values, [
                    'first_name' => $first_name,
                    'surname' => $surname
                ]);
                
                $success = "Patient updated successfully!";
                
                // Refresh patient data
                $patient = array_merge($patient, [
                    'first_name' => $first_name,
                    'surname' => $surname,
                    'age' => $age,
                    'date_of_birth' => $date_of_birth,
                    'sex' => $sex,
                    'village' => $village,
                    'sub_county' => $sub_county,
                    'county' => $county,
                    'district' => $district,
                    'contact_number' => $contact_number,
                    'next_of_kin_name' => $next_of_kin_name,
                    'next_of_kin_relationship' => $next_of_kin_relationship,
                    'next_of_kin_contact_number' => $next_of_kin_contact_number,
                    'tribe' => $tribe,
                    'race' => $race,
                    'hospital' => $hospital,
                    'unit' => $unit,
                    'ward' => $ward,
                    'ip_number' => $ip_number,
                    'op_number' => $op_number
                ]);
                
                // Redirect after 2 seconds
                header("refresh:2;url=view.php?id={$patient_id}");
            } else {
                $error = "Error updating patient: " . $conn->error;
            }
            
            $stmt->close();
        }
    }
}

require_once '../../includes/header.php';
//require_once '../../includes/navigation.php';
?>

<div class="container">
    <div class="form-container" style="max-width: 900px;">
        <div class="form-header">
            <h2>Edit Patient</h2>
            <p>Update patient information for <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']); ?></p>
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
                               value="<?php echo htmlspecialchars($patient['first_name']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Surname <span class="required">*</span></label>
                        <input type="text" name="surname" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['surname']); ?>">
                    </div>
                </div>
                
                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Date of Birth <span class="required">*</span></label>
                        <input type="date" name="date_of_birth" class="form-control" required
                               value="<?php echo $patient['date_of_birth']; ?>"
                               max="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Age <span class="required">*</span></label>
                        <input type="number" name="age" class="form-control" required min="1" max="120"
                               value="<?php echo $patient['age']; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Sex <span class="required">*</span></label>
                        <select name="sex" class="form-control" required>
                            <option value="">Select Sex</option>
                            <option value="female" <?php echo $patient['sex'] == 'female' ? 'selected' : ''; ?>>Female</option>
                            <option value="male" <?php echo $patient['sex'] == 'male' ? 'selected' : ''; ?>>Male</option>
                            <option value="other" <?php echo $patient['sex'] == 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
    <div class="form-group">
        <label>HIV Status</label>
        <select name="hiv_status" class="form-control">
            <option value="">Select Status</option>
            <option value="positive" <?php echo $patient['hiv_status'] == 'positive' ? 'selected' : ''; ?>>Positive</option>
            <option value="negative" <?php echo $patient['hiv_status'] == 'negative' ? 'selected' : ''; ?>>Negative</option>
            <option value="unknown" <?php echo $patient['hiv_status'] == 'unknown' ? 'selected' : ''; ?>>Unknown</option>
        </select>
    </div>
</div>


                
                <div class="form-row">
                    <div class="form-group">
                        <label>Tribe</label>
                        <input type="text" name="tribe" class="form-control"
                               value="<?php echo htmlspecialchars($patient['tribe']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Race</label>
                        <input type="text" name="race" class="form-control"
                               value="<?php echo htmlspecialchars($patient['race']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Location Section -->
            <div class="form-section">
                <h3 class="form-section-title">Location Information</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Village <span class="required">*</span></label>
                        <input type="text" name="village" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['village']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Sub-County <span class="required">*</span></label>
                        <input type="text" name="sub_county" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['sub_county']); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>County <span class="required">*</span></label>
                        <input type="text" name="county" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['county']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>District <span class="required">*</span></label>
                        <input type="text" name="district" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['district']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Contact Information Section -->
            <div class="form-section">
                <h3 class="form-section-title">Contact Information</h3>
                
                <div class="form-group">
                    <label>Contact Number <span class="required">*</span></label>
                    <input type="tel" name="contact_number" class="form-control" required
                           value="<?php echo htmlspecialchars($patient['contact_number']); ?>">
                </div>
                
                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Next of Kin Name</label>
                        <input type="text" name="next_of_kin_name" class="form-control"
                               value="<?php echo htmlspecialchars($patient['next_of_kin_name']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Relationship</label>
                        <input type="text" name="next_of_kin_relationship" class="form-control"
                               value="<?php echo htmlspecialchars($patient['next_of_kin_relationship']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Next of Kin Contact</label>
                        <input type="tel" name="next_of_kin_contact_number" class="form-control"
                               value="<?php echo htmlspecialchars($patient['next_of_kin_contact_number']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Hospital Information Section -->
            <div class="form-section">
                <h3 class="form-section-title">Hospital Information</h3>
                
                <div class="form-group">
                    <label>Hospital <span class="required">*</span></label>
                    <input type="text" name="hospital" class="form-control" required
                           value="<?php echo htmlspecialchars($patient['hospital']); ?>">
                </div>
                
                <div class="form-row three-col">
                    <div class="form-group">
                        <label>Unit <span class="required">*</span></label>
                        <input type="text" name="unit" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['unit']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Ward <span class="required">*</span></label>
                        <input type="text" name="ward" class="form-control" required
                               value="<?php echo htmlspecialchars($patient['ward']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <!-- Empty for alignment -->
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>IP Number</label>
                        <input type="text" name="ip_number" class="form-control"
                               value="<?php echo htmlspecialchars($patient['ip_number']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>OP Number</label>
                        <input type="text" name="op_number" class="form-control"
                               value="<?php echo htmlspecialchars($patient['op_number']); ?>">
                    </div>
                </div>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Update Patient</button>
                <a href="view.php?id=<?php echo $patient_id; ?>" class="btn btn-secondary">Cancel</a>
                <a href="list.php" class="btn btn-outline">Back to List</a>
            </div>
        </form>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>