<?php
/**
 * Approve Microscopy Resulted Images - Admin Only
 */

$pageTitle = "Approve Microscopy Resulted Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requireAdmin();

// Helper function to parse microscopy_results with subtypes
function parseMicroscopy Result($Microscopy Result) {
    if (empty($Microscopy Result)) {
        return ['main' => '', 'subtype' => '', 'full' => ''];
    }
    
    if (strpos($Microscopy Result, ' - ') !== false) {
        $parts = explode(' - ', $Microscopy Result, 2);
        return [
            'main' => trim($parts[0]),
            'subtype' => trim($parts[1]),
            'full' => $Microscopy Result
        ];
    }
    
    return ['main' => trim($Microscopy Result), 'subtype' => '', 'full' => $Microscopy Result];
}

// Helper function to get display Microscopy Result
function getDisplayMicroscopy Result($Microscopy Result) {
    $parsed = parseMicroscopy Result($Microscopy Result);
    
    $microscopy_results = [
        'normal' => 'Normal',
        'benign' => 'Benign',
        'LSIL' => 'LSIL (CIN I)',
        'HSIL' => 'HSIL (CIN II/CIN III)',
        'invasive_carcinoma' => 'Invasive Carcinoma',
        'other_malignancy' => 'Other Malignancy',
        
        // Subtypes
        'squamous_cell_carcinoma' => 'Squamous Cell Carcinoma',
        'adenocarcinoma' => 'Adenocarcinoma',
        'adenosquamous_carcinoma' => 'Adenosquamous Carcinoma',
        'other_carcinoma' => 'Other Carcinoma',
        'sarcoma' => 'Sarcoma',
        'carcinosarcoma' => 'Carcinosarcoma',
        'other_malignancy_type' => 'Other Malignancy'
    ];
    
    $mainMicroscopy Result = $microscopy_results[$parsed['main']] ?? ucwords(str_replace('_', ' ', $parsed['main']));
    
    if (!empty($parsed['subtype'])) {
        $subtypeMicroscopy Result = $microscopy_results[$parsed['subtype']] ?? ucwords(str_replace('_', ' ', $parsed['subtype']));
        return $mainMicroscopy Result . ' - ' . $subtypeMicroscopy Result;
    }
    
    return $mainMicroscopy Result;
}

// Helper function to get Microscopy Result color
function getMicroscopy ResultColor($Microscopy Result) {
    $parsed = parseMicroscopy Result($Microscopy Result);
    
    $colors = [
        'normal' => '#48bb78',
        'benign' => '#4299e1',
        'LSIL' => '#ecc94b',
        'HSIL' => '#ed8936',
        'invasive_carcinoma' => '#f56565',
        'other_malignancy' => '#9f7aea'
    ];
    
    return $colors[$parsed['main']] ?? '#718096';
}

// Handle approval/rejection
if (isPost()) {
    $image_id = intval(post('image_id'));
    $action = sanitize(post('action'));
    
    if ($action === 'approve') {
    $approved_by = getCurrentUserId();
    $approved_at = date('Y-m-d H:i:s');
    
    $query = "UPDATE images 
              SET Microscopy Result_approved = 1,
                  approved_by = ?,
                  approved_at = ?
              WHERE image_id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isi', $approved_by, $approved_at, $image_id);
    $stmt->execute();
    
    // Clear all Microscopy Result-related caches
    $conn->query("DELETE FROM system_config WHERE config_key IN ('Microscopy Resulting_stats', 'Microscopy Result_stats')");
    
    $_SESSION['success_message'] = 'Microscopy Result approved successfully!';
        
    } elseif ($action === 'reject') {
        $query = "UPDATE images 
                  SET is_Microscopy Resulted = 0,
                      ground_truth_Microscopy Result = NULL,
                      Microscopy Result_approved = 0
                  WHERE image_id = ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param('i', $image_id);
        $stmt->execute();
        
        $_SESSION['success_message'] = 'Microscopy Result rejected. Image returned to unMicroscopy Resulted pool.';
    }
    
    redirect('approve-microscopy_results.php');
}

// Get pending microscopy_results
$query = "SELECT i.*, s.specimen_number, p.first_name, p.surname, 
          u.full_name as Microscopy Resulter_name
          FROM images i
          LEFT JOIN specimens s ON i.specimen_id = s.specimen_id
          LEFT JOIN patients p ON i.patient_id = p.patient_id
          LEFT JOIN users u ON i.Microscopy Resulted_by = u.user_id
          WHERE i.is_Microscopy Resulted = 1 AND i.Microscopy Result_approved = 0
          ORDER BY i.Microscopy Resulted_at DESC";

$result = $conn->query($query);

// Get counts
$pending_count = $result->num_rows;

require_once '../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-check-double"></i> Approve Microscopy Resulted Images</h1>
    <p>Review and approve microscopy_results before they appear in the gallery</p>
</div>

<?php if (isset($_SESSION['success_message'])): ?>
    <?php echo showSuccess($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
<?php endif; ?>

<!-- Statistics -->
<div class="stats-grid" style="grid-template-columns: repeat(2, 1fr);">
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #f56565, #e53e3e);">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo $pending_count; ?></div>
            <div class="stat-Microscopy Result">Pending Approval</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #48bb78, #38a169);">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <?php
            $approved_query = "SELECT COUNT(*) as count FROM images WHERE Microscopy Result_approved = 1";
            $approved_count = $conn->query($approved_query)->fetch_assoc()['count'];
            ?>
            <div class="stat-value"><?php echo $approved_count; ?></div>
            <div class="stat-Microscopy Result">Approved microscopy_results</div>
        </div>
    </div>
</div>

<!-- Pending microscopy_results -->
<?php if ($result->num_rows > 0): ?>
<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 1.5rem; margin-top: 2rem;">
    <?php while ($image = $result->fetch_assoc()): ?>
    <?php
    // Parse the Microscopy Result
    $Microscopy ResultInfo = parseMicroscopy Result($image['ground_truth_Microscopy Result']);
    $displayMicroscopy Result = getDisplayMicroscopy Result($image['ground_truth_Microscopy Result']);
    $color = getMicroscopy ResultColor($image['ground_truth_Microscopy Result']);
    $confidence = $image['Microscopy Resulting_confidence'] ?? 'medium';
    ?>
    <div class="card">
        <div style="position: relative;">
            <img src="<?php echo htmlspecialchars($image['thumbnail_url'] ?: $image['storage_url']); ?>" 
                 alt="Image"
                 style="width: 100%; height: 250px; object-fit: cover; border-radius: 12px 12px 0 0;">
            
            <div style="position: absolute; top: 10px; left: 10px; background: <?php echo $color; ?>; color: white; padding: 8px 16px; border-radius: 8px; font-weight: 700; max-width: 70%; font-size: 0.875rem; line-height: 1.3;">
                <?php echo htmlspecialchars($displayMicroscopy Result); ?>
            </div>
            
            <div style="position: absolute; top: 10px; right: 10px; background: rgba(0,0,0,0.7); color: white; padding: 6px 12px; border-radius: 6px; font-size: 0.875rem;">
                <?php echo strtoupper($confidence); ?>
            </div>
        </div>
        
        <div class="card-body">
            <div style="margin-bottom: 1rem;">
                <p style="margin: 0.25rem 0; font-size: 0.875rem;">
                    <strong>Specimen:</strong> <?php echo htmlspecialchars($image['specimen_number'] ?? 'N/A'); ?>
                </p>
                <p style="margin: 0.25rem 0; font-size: 0.875rem;">
                    <strong>Patient:</strong> <?php echo htmlspecialchars($image['first_name'] . ' ' . $image['surname']); ?>
                </p>
                <p style="margin: 0.25rem 0; font-size: 0.875rem;">
                    <strong>Magnification:</strong> <?php echo htmlspecialchars($image['magnification'] ?? 'N/A'); ?>
                </p>
                <p style="margin: 0.25rem 0; font-size: 0.875rem;">
                    <strong>Microscopy Resulted by:</strong> <?php echo htmlspecialchars($image['Microscopy Resulter_name'] ?? 'Unknown'); ?>
                </p>
                <p style="margin: 0.25rem 0; font-size: 0.875rem;">
                    <strong>Microscopy Resulted on:</strong> <?php echo date('M d, Y H:i', strtotime($image['Microscopy Resulted_at'])); ?>
                </p>
                
                <?php if (!empty($Microscopy ResultInfo['subtype'])): ?>
                <div style="margin-top: 0.75rem; padding: 0.5rem; background: #edf2f7; border-radius: 6px; border-left: 3px solid <?php echo $color; ?>;">
                    <p style="margin: 0; font-size: 0.875rem;">
                        <strong>Subtype:</strong> <?php echo htmlspecialchars(getDisplayMicroscopy Result($Microscopy ResultInfo['subtype'])); ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($image['Microscopy Resulting_notes'])): ?>
            <div style="padding: 0.75rem; background: #f7fafc; border-radius: 6px; margin-bottom: 1rem;">
                <strong style="font-size: 0.875rem;">Notes:</strong>
                <p style="margin: 0.25rem 0 0 0; font-size: 0.875rem;">
                    <?php echo htmlspecialchars($image['Microscopy Resulting_notes']); ?>
                </p>
            </div>
            <?php endif; ?>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="image_id" value="<?php echo $image['image_id']; ?>">
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="btn btn-success" style="width: 100%;">
                        <i class="fas fa-check"></i> Approve
                    </button>
                </form>
                
                <form method="POST" style="margin: 0;" onsubmit="return confirm('Reject this Microscopy Result? Image will return to unMicroscopy Resulted state.');">
                    <input type="hidden" name="image_id" value="<?php echo $image['image_id']; ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" class="btn btn-danger" style="width: 100%;">
                        <i class="fas fa-times"></i> Reject
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endwhile; ?>
</div>
<?php else: ?>
<div class="empty-state">
    <i class="fas fa-check-double"></i>
    <h3>No microscopy_results pending approval</h3>
    <p>All Microscopy Resulted images have been reviewed!</p>
</div>
<?php endif; ?>

<?php require_once '../../includes/footer.php'; ?>
