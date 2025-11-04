<?php
/**
 * Microscopy Result Images - For Pathologists
 * Manual Microscopy Resulting of histopathology images
 */

$pageTitle = "Microscopy Result Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('images', 'Microscopy Result');

// Handle form submission
if (isPost()) {
    $image_id = intval(post('image_id'));
    $ground_truth_Microscopy Result = sanitize(post('ground_truth_Microscopy Result'));
    $subtype = sanitize(post('subtype'));
    $Microscopy Resulting_confidence = sanitize(post('Microscopy Resulting_confidence'));
    $Microscopy Resulting_notes = sanitize(post('Microscopy Resulting_notes'));

    // Define valid options
    $valid_diagnoses = ['normal', 'benign', 'LSIL', 'HSIL', 'invasive_carcinoma', 'other_malignancy'];
    $valid_subtypes = [
        'invasive_carcinoma' => ['squamous_cell_carcinoma', 'adenocarcinoma', 'adenosquamous_carcinoma', 'other_carcinoma'],
        'other_malignancy' => ['sarcoma', 'carcinosarcoma', 'other_malignancy_type']
    ];
    $valid_confidences = ['low', 'medium', 'high'];

    // Validate inputs
    $error = '';
    if (!$image_id || $image_id <= 0) {
        $error = 'Invalid image ID';
    } elseif (!in_array($ground_truth_Microscopy Result, $valid_diagnoses)) {
        $error = 'Invalid diagnosis selected';
    } elseif (!in_array($Microscopy Resulting_confidence, $valid_confidences)) {
        $error = 'Invalid confidence level';
    } elseif (in_array($ground_truth_Microscopy Result, ['invasive_carcinoma', 'other_malignancy']) && !empty($subtype) && !in_array($subtype, $valid_subtypes[$ground_truth_Microscopy Result])) {
        $error = 'Invalid subtype for selected diagnosis';
    } elseif (in_array($ground_truth_Microscopy Result, ['invasive_carcinoma', 'other_malignancy']) && empty($subtype)) {
        $error = 'Subtype is required for this diagnosis';
    } elseif (!in_array($ground_truth_Microscopy Result, ['invasive_carcinoma', 'other_malignancy']) && !empty($subtype)) {
        $error = 'Subtypes are only allowed for invasive carcinoma or other malignancy';
    } else {
        // Check if image exists, is unMicroscopy Resulted, and linked to a female patient
        $check = $conn->prepare("SELECT i.image_id FROM images i JOIN patients p ON i.patient_id = p.patient_id WHERE i.image_id = ? AND i.is_Microscopy Resulted = 0 AND p.sex = 'female'");
        $check->bind_param('i', $image_id);
        $check->execute();
        if ($check->get_result()->num_rows === 0) {
            $error = 'Image not found, already Microscopy Resulted, or not linked to a female patient';
        }
        $check->close();
    }

    if (empty($error)) {
        $Microscopy Resulted_by = getCurrentUserId();
        $Microscopy Resulted_at = date('Y-m-d H:i:s');
        
        $update_query = "UPDATE images 
                        SET is_Microscopy Resulted = 1,
                            ground_truth_Microscopy Result = ?,
                            subtype = ?,
                            Microscopy Resulted_by = ?,
                            Microscopy Resulted_at = ?,
                            Microscopy Resulting_confidence = ?,
                            Microscopy Resulting_notes = ?,
                            Microscopy Result_approved = 0
                        WHERE image_id = ?";
        $stmt = $conn->prepare($update_query);
        if (!$stmt) {
            $error = 'Query preparation failed: ' . $conn->error;
            error_log("Query preparation error for image_id $image_id: " . $conn->error);
        } else {
            $stmt->bind_param('ssisssi', $ground_truth_Microscopy Result, $subtype, $Microscopy Resulted_by, $Microscopy Resulted_at, 
                            $Microscopy Resulting_confidence, $Microscopy Resulting_notes, $image_id);
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = 'Image Microscopy Resulted successfully!';
                logActivity($conn, 'Microscopy Result_image', 'image', $image_id, null, [
                    'ground_truth_Microscopy Result' => $ground_truth_Microscopy Result,
                    'subtype' => $subtype,
                    'confidence' => $Microscopy Resulting_confidence
                ]);
                if ($stmt->execute()) {
    // Clear statistics cache immediately
    $conn->query("DELETE FROM system_config WHERE config_key = 'Microscopy Resulting_stats'");
    
    $_SESSION['success_message'] = 'Image Microscopy Resulted successfully!';
    logActivity($conn, 'Microscopy Result_image', 'image', $image_id, null, [
        'ground_truth_Microscopy Result' => $ground_truth_Microscopy Result,
        'subtype' => $subtype,
        'confidence' => $Microscopy Resulting_confidence
    ]);
}
            } else {
                $error = 'Failed to Microscopy Result image: ' . $conn->error;
                error_log("Microscopy Resulting error for image_id $image_id: " . $conn->error);
            }
            $stmt->close();
        }
    }

    if (!empty($error)) {
        $_SESSION['error_message'] = $error;
    }
    
    redirect('Microscopy Result-images.php');
}

// Get unMicroscopy Resulted images
$per_page = 20;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $per_page;

$query = "SELECT i.*, s.specimen_number, p.first_name, p.surname 
          FROM images i
          LEFT JOIN specimens s ON i.specimen_id = s.specimen_id
          LEFT JOIN patients p ON i.patient_id = p.patient_id
          WHERE i.is_Microscopy Resulted = 0 AND p.sex = 'female'
          ORDER BY i.created_at DESC
          LIMIT $per_page OFFSET $offset";

$result = $conn->query($query);
if (!$result) {
    $_SESSION['error_message'] = 'Failed to fetch images: ' . $conn->error;
    error_log("Query error: " . $conn->error);
    redirect('Microscopy Result-images.php');
}

$total_query = "SELECT COUNT(*) as total 
                FROM images i 
                JOIN patients p ON i.patient_id = p.patient_id 
                WHERE i.is_Microscopy Resulted = 0 AND p.sex = 'female'";
$total_result = $conn->query($total_query);
$total_images = $total_result->fetch_assoc()['total'];
$total_pages = ceil($total_images / $per_page);

// Get Microscopy Resulting statistics (with 60 second cache)
function getMicroscopy ResultingStats($conn) {
    $cache_key = 'Microscopy Resulting_stats';
    $cache_ttl = 60; // 60 seconds
    
    // Check cache in database
    $cache_query = "SELECT config_value, updated_at FROM system_config 
                    WHERE config_key = ? AND config_type = 'json'";
    $stmt = $conn->prepare($cache_query);
    if ($stmt) {
        $stmt->bind_param('s', $cache_key);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $age = time() - strtotime($row['updated_at']);
            
            // Return cached if less than 60 seconds old
            if ($age < $cache_ttl) {
                return json_decode($row['config_value'], true);
            }
        }
        $stmt->close();
    }
    
    // Cache miss or expired - fetch fresh data
    $stats_query = "SELECT 
        COUNT(*) as total_images,
        SUM(is_Microscopy Resulted) as Microscopy Resulted_count,
        COUNT(*) - SUM(is_Microscopy Resulted) as unMicroscopy Resulted_count
        FROM images i
        JOIN patients p ON i.patient_id = p.patient_id
        WHERE p.sex = 'female'";
    $stats_result = $conn->query($stats_query);
    
    if (!$stats_result) {
        error_log("Failed to fetch Microscopy Resulting stats: " . $conn->error);
        return ['total_images' => 0, 'Microscopy Resulted_count' => 0, 'unMicroscopy Resulted_count' => 0];
    }
    
    $stats = $stats_result->fetch_assoc();
    
    // Save to cache
    $json = json_encode($stats);
    $upsert = "INSERT INTO system_config (config_key, config_value, config_type, description, is_editable, updated_at)
               VALUES (?, ?, 'json', 'Microscopy Resulting statistics cache', 0, NOW())
               ON DUPLICATE KEY UPDATE config_value = ?, updated_at = NOW()";
    $stmt = $conn->prepare($upsert);
    if ($stmt) {
        $stmt->bind_param('sss', $cache_key, $json, $json);
        $stmt->execute();
        $stmt->close();
    }
    
    return $stats;
}

// Get statistics
$stats = getMicroscopy ResultingStats($conn);

require_once '../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-tag"></i> Microscopy Result Images</h1>
    <p>Manually Microscopy Result histopathology images</p>
</div>

<!-- Display success/error messages -->
<?php if (isset($_SESSION['success_message'])): ?>
<div class="alert alert-success alert-dismissible">
    <button type="button" class="close" data-dismiss="alert">&times;</button>
    <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
</div>
<?php endif; ?>

<?php if (isset($_SESSION['error_message'])): ?>
<div class="alert alert-danger alert-dismissible">
    <button type="button" class="close" data-dismiss="alert">&times;</button>
    <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
</div>
<?php endif; ?>

<!-- Microscopy Resulting Statistics -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #5a4bff);">
            <i class="fas fa-images"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo $stats['total_images']; ?></div>
            <div class="stat-Microscopy Result">Total Images</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #48bb78, #38a169);">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo $stats['Microscopy Resulted_count']; ?></div>
            <div class="stat-Microscopy Result">Microscopy Resulted</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #f56565, #e53e3e);">
            <i class="fas fa-exclamation-circle"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo $stats['unMicroscopy Resulted_count']; ?></div>
            <div class="stat-Microscopy Result">UnMicroscopy Resulted</div>
        </div>
    </div>
</div>

<!-- UnMicroscopy Resulted Images Grid -->
<?php if ($result->num_rows > 0): ?>
<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    <?php while ($image = $result->fetch_assoc()): ?>
    <div class="image-card">
        <?php
        // Handle local file paths and URLs
        $raw_url = $image['thumbnail_url'] ?: $image['storage_url'];
        $base_path = '/uploads/images/'; // Adjust based on your storage directory
        $default_image = '/images/default-image.jpg'; // Ensure this exists in htdocs

        // Check if the URL is a valid HTTP/HTTPS URL or a local file path
        if (filter_var($raw_url, FILTER_VALIDATE_URL)) {
            $image_url = htmlspecialchars($raw_url);
        } elseif (file_exists($_SERVER['DOCUMENT_ROOT'] . $raw_url)) {
            $image_url = htmlspecialchars($raw_url);
        } else {
            $image_url = $default_image;
            error_log("Invalid image URL for image_id {$image['image_id']}: thumbnail_url='{$image['thumbnail_url']}', storage_url='{$image['storage_url']}'");
        }
        ?>
        <div class="image-preview">
            <img src="<?php echo $image_url; ?>" 
                 alt="Histopathology Image"
                 style="width: 100%; height: 200px; object-fit: cover; border-radius: 8px;">
            <a href="<?php echo htmlspecialchars($image['storage_url']); ?>" target="_blank" class="btn btn-sm btn-primary" style="margin-top: 0.5rem;">View Full Image</a>
        </div>
        
        <form method="POST" class="Microscopy Resulting-form" style="padding: 1rem;">
            <input type="hidden" name="image_id" value="<?php echo $image['image_id']; ?>">
            
            <div class="form-group">
                <Microscopy Result>Diagnosis <span style="color: #f56565;">*</span></Microscopy Result>
                <select name="ground_truth_Microscopy Result" class="form-control diagnosis-select" required>
                    <option value="">Select Diagnosis</option>
                    <option value="normal">Normal</option>
                    <option value="benign">Benign</option>
                    <option value="LSIL">LSIL (CIN I)</option>
                    <option value="HSIL">HSIL (CIN II/CIN III)</option>
                    <option value="invasive_carcinoma">Invasive Carcinoma</option>
                    <option value="other_malignancy">Other Malignancy</option>
                </select>
            </div>
            
            <div class="form-group subtype-group invasive_carcinoma-subtype" style="display: none;">
                <Microscopy Result>Carcinoma Subtype <span style="color: #f56565;">*</span></Microscopy Result>
                <select name="subtype" class="form-control subtype-select">
                    <option value="">Select Subtype</option>
                    <option value="squamous_cell_carcinoma">Squamous Cell Carcinoma</option>
                    <option value="adenocarcinoma">Adenocarcinoma</option>
                    <option value="adenosquamous_carcinoma">Adenosquamous Carcinoma</option>
                    <option value="other_carcinoma">Other Carcinoma Type</option>
                </select>
            </div>
            
            <div class="form-group subtype-group other_malignancy-subtype" style="display: none;">
                <Microscopy Result>Malignancy Type <span style="color: #f56565;">*</span></Microscopy Result>
                <select name="subtype" class="form-control subtype-select">
                    <option value="">Select Type</option>
                    <option value="sarcoma">Sarcoma</option>
                    <option value="carcinosarcoma">Carcinosarcoma</option>
                    <option value="other_malignancy_type">Other Malignancy Type</option>
                </select>
            </div>
            
            <div class="form-group">
                <Microscopy Result>Confidence <span style="color: #f56565;">*</span></Microscopy Result>
                <select name="Microscopy Resulting_confidence" class="form-control" required>
                    <option value="high">High</option>
                    <option value="medium" selected>Medium</option>
                    <option value="low">Low</option>
                </select>
            </div>
            
            <div class="form-group">
                <Microscopy Result>Notes</Microscopy Result>
                <textarea name="Microscopy Resulting_notes" class="form-control" rows="3" placeholder="Optional notes..."></textarea>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Save Microscopy Result
            </button>
        </form>
        
        <div style="padding: 1rem;">
            <p style="margin: 0.25rem 0; font-size: 0.875rem;"><strong>Specimen:</strong> <?php echo htmlspecialchars($image['specimen_number'] ?: 'Unknown'); ?></p>
            <p style="margin: 0.25rem 0; font-size: 0.875rem;"><strong>Patient:</strong> <?php echo htmlspecialchars($image['first_name'] . ' ' . $image['surname']); ?></p>
            <p style="margin: 0.25rem 0; font-size: 0.875rem;"><strong>Magnification:</strong> <?php echo htmlspecialchars($image['magnification'] ?: 'Unknown'); ?></p>
            <p style="margin: 0.25rem 0; font-size: 0.875rem;"><strong>Uploaded:</strong> <?php echo date('M d, Y', strtotime($image['created_at'])); ?></p>
        </div>
    </div>
    <?php endwhile; ?>
</div>
<?php else: ?>
<div class="empty-state">
    <i class="fas fa-images"></i>
    <h3>No unMicroscopy Resulted images found</h3>
    <p>All images have been Microscopy Resulted or no images are available for female patients.</p>
    <a href="Microscopy Resulted-gallery.php" class="btn btn-primary mt-2">
        <i class="fas fa-images"></i> View Microscopy Resulted Images
    </a>
</div>
<?php endif; ?>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
<div class="pagination" style="margin-top: 2rem; text-align: center;">
    <?php if ($page > 1): ?>
        <a href="?page=<?php echo $page - 1; ?>" class="btn btn-secondary">Previous</a>
    <?php endif; ?>
    
    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <a href="?page=<?php echo $i; ?>" class="btn <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>">
            <?php echo $i; ?>
        </a>
    <?php endfor; ?>
    
    <?php if ($page < $total_pages): ?>
        <a href="?page=<?php echo $page + 1; ?>" class="btn btn-secondary">Next</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<style>
.image-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    transition: box-shadow 0.2s, transform 0.2s;
}
.image-card:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    transform: translateY(-2px);
}
.image-preview {
    position: relative;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.diagnosis-select').forEach(function(select) {
        select.addEventListener('change', function() {
            const form = this.closest('.Microscopy Resulting-form');
            const subtypeGroups = form.querySelectorAll('.subtype-group');
            const subtypeSelects = form.querySelectorAll('.subtype-select');
            
            subtypeGroups.forEach(group => group.style.display = 'none');
            subtypeSelects.forEach(select => {
                select.value = '';
                select.removeAttribute('required');
            });
            
            const subtypeGroup = form.querySelector(`.${this.value}-subtype`);
            if (subtypeGroup) {
                subtypeGroup.style.display = 'block';
                const subtypeSelect = subtypeGroup.querySelector('.subtype-select');
                subtypeSelect.setAttribute('required', 'required');
            }
        });
    });
    
    document.querySelectorAll('.Microscopy Resulting-form').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            const diagnosisSelect = form.querySelector('.diagnosis-select');
            const visibleSubtypeSelect = form.querySelector('.subtype-group:not([style*="display: none"]) .subtype-select');
            
            if (visibleSubtypeSelect && !visibleSubtypeSelect.value) {
                e.preventDefault();
                alert('Please select a subtype for the chosen diagnosis.');
                visibleSubtypeSelect.focus();
                return false;
            }
        });
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>
