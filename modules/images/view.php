<?php
/**
 * View Image - TB AI Validation Platform
 * View detailed information about a single image
 */

$pageTitle = "View Image";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Get image ID
$image_id = intval($_GET['id'] ?? 0);

if ($image_id <= 0) {
    $_SESSION['error_message'] = 'Invalid image ID.';
    header('Location: list.php');
    exit();
}

// Fetch image details with related data
$query = "SELECT i.*, 
          s.slide_code, s.lab_number, s.collection_date, s.staining_date, 
          s.sample_type, s.staining_method, s.smear_grade, s.status as slide_status,
          p.patient_number, p.first_name, p.surname, p.age, p.gender,
          u.username as uploaded_by_name
          FROM images i
          LEFT JOIN slides s ON i.slide_id = s.slide_id
          LEFT JOIN patients p ON s.patient_id = p.patient_id
          LEFT JOIN users u ON i.uploaded_by = u.user_id
          WHERE i.image_id = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $image_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error_message'] = 'Image not found.';
    header('Location: list.php');
    exit();
}

$image = $result->fetch_assoc();
$stmt->close();

// Check if AI analysis exists (get both ResNet and DenseNet results)
$ai_results = [];
$table_check = $conn->query("SHOW TABLES LIKE 'ai_results'");
if ($table_check && $table_check->num_rows > 0) {
    // Get ResNet result
    $resnet_query = "SELECT * FROM ai_results 
                     WHERE slide_id = ? AND model_name = 'resnet' 
                     ORDER BY analysis_datetime DESC LIMIT 1";
    $stmt = $conn->prepare($resnet_query);
    if ($stmt) {
        $stmt->bind_param("i", $image['slide_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $ai_results['resnet'] = $result->fetch_assoc();
        $stmt->close();
    }
    
    // Get DenseNet result
    $densenet_query = "SELECT * FROM ai_results 
                       WHERE slide_id = ? AND model_name = 'densenet' 
                       ORDER BY analysis_datetime DESC LIMIT 1";
    $stmt = $conn->prepare($densenet_query);
    if ($stmt) {
        $stmt->bind_param("i", $image['slide_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $ai_results['densenet'] = $result->fetch_assoc();
        $stmt->close();
    }
    
    // Get Ensemble result (if exists)
    $ensemble_query = "SELECT * FROM ai_results 
                       WHERE slide_id = ? AND model_name = 'ensemble' 
                       ORDER BY analysis_datetime DESC LIMIT 1";
    $stmt = $conn->prepare($ensemble_query);
    if ($stmt) {
        $stmt->bind_param("i", $image['slide_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $ai_results['ensemble'] = $result->fetch_assoc();
        $stmt->close();
    }
}

require_once '../../includes/header.php';
?>

<div class="container-fluid mt-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../dashboard/index.php">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="list.php">Images</a></li>
            <li class="breadcrumb-item active">Image #<?= $image_id ?></li>
        </ol>
    </nav>

    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2>
                <i class="fas fa-image"></i> Image #<?= $image_id ?>
                <?php
                $status_colors = [
                    'uploaded' => 'warning',
                    'quality_checked' => 'info',
                    'ready_for_ai' => 'success',
                    'ai_analyzed' => 'primary',
                    'reviewed' => 'dark'
                ];
                $badge_color = $status_colors[$image['status']] ?? 'secondary';
                ?>
                <span class="badge bg-<?= $badge_color ?>">
                    <?= ucfirst(str_replace('_', ' ', $image['status'])) ?>
                </span>
            </h2>
            <p class="text-muted mb-0">
                Slide: <strong><?= htmlspecialchars($image['slide_code']) ?></strong> | 
                Patient: <strong><?= htmlspecialchars($image['first_name'] . ' ' . $image['surname']) ?></strong>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <a href="list.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> Back to Gallery
            </a>
            <?php if (hasPermission('images', 'delete')): ?>
            <a href="delete.php?id=<?= $image_id ?>" class="btn btn-outline-danger" 
               onclick="return confirm('Delete this image?')">
                <i class="fas fa-trash"></i> Delete
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="row">
        <!-- Image Display -->
        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-image"></i> Image Preview</h5>
                    <a href="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" 
                       target="_blank" class="btn btn-sm btn-light">
                        <i class="fas fa-expand"></i> Full Size
                    </a>
                </div>
                <div class="card-body text-center p-0">
                    <img src="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" 
                         alt="<?= htmlspecialchars($image['filename']) ?>"
                         class="img-fluid"
                         style="max-height: 600px; width: auto;">
                </div>
            </div>

            <!-- Quality Assessment -->
            <?php if (!empty($image['overall_quality'])): ?>
            <div class="card mt-3">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-check-circle"></i> Quality Assessment</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="small text-muted">Overall Quality</label>
                            <?php
                            $quality_colors = [
                                'excellent' => 'success',
                                'good' => 'primary',
                                'acceptable' => 'info',
                                'poor' => 'warning',
                                'reject' => 'danger'
                            ];
                            $quality_color = $quality_colors[$image['overall_quality']] ?? 'secondary';
                            ?>
                            <div>
                                <span class="badge bg-<?= $quality_color ?> fs-6">
                                    <?= ucfirst($image['overall_quality']) ?>
                                </span>
                            </div>
                        </div>
                        
                        <?php if ($image['focus_score']): ?>
                        <div class="col-md-3 mb-3">
                            <label class="small text-muted">Focus Score</label>
                            <div class="progress" style="height: 25px;">
                                <div class="progress-bar bg-primary" role="progressbar" 
                                     style="width: <?= $image['focus_score'] ?>%">
                                    <?= number_format($image['focus_score'], 1) ?>%
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($image['brightness_score']): ?>
                        <div class="col-md-3 mb-3">
                            <label class="small text-muted">Brightness Score</label>
                            <div class="progress" style="height: 25px;">
                                <div class="progress-bar bg-warning" role="progressbar" 
                                     style="width: <?= $image['brightness_score'] ?>%">
                                    <?= number_format($image['brightness_score'], 1) ?>%
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($image['contrast_score']): ?>
                        <div class="col-md-3 mb-3">
                            <label class="small text-muted">Contrast Score</label>
                            <div class="progress" style="height: 25px;">
                                <div class="progress-bar bg-info" role="progressbar" 
                                     style="width: <?= $image['contrast_score'] ?>%">
                                    <?= number_format($image['contrast_score'], 1) ?>%
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($image['artifacts_detected']): ?>
                    <div class="alert alert-warning mt-2 mb-0">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <strong>Artifacts Detected:</strong> 
                        <?= htmlspecialchars($image['artifact_description'] ?? 'Yes') ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- AI Analysis Results -->
            <?php if (!empty($ai_results['resnet']) || !empty($ai_results['densenet']) || !empty($ai_results['ensemble'])): ?>
            <div class="card mt-3">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-robot"></i> AI Analysis Results</h5>
                </div>
                <div class="card-body">
                    
                    <!-- ResNet Results -->
                    <?php if (!empty($ai_results['resnet'])): ?>
                    <div class="mb-4">
                        <h6 class="border-bottom pb-2">
                            <i class="fas fa-brain"></i> ResNet Model 
                            <small class="text-muted">(<?= htmlspecialchars($ai_results['resnet']['model_version']) ?>)</small>
                        </h6>
                        <div class="row">
                            <div class="col-md-4">
                                <label class="small text-muted">Prediction:</label>
                                <?php
                                $pred_colors = ['positive' => 'danger', 'negative' => 'success', 'indeterminate' => 'warning'];
                                $pred_color = $pred_colors[$ai_results['resnet']['prediction']] ?? 'secondary';
                                ?>
                                <div>
                                    <span class="badge bg-<?= $pred_color ?> fs-6">
                                        <?= ucfirst($ai_results['resnet']['prediction']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted">Confidence Score:</label>
                                <div class="progress" style="height: 25px;">
                                    <div class="progress-bar bg-primary" role="progressbar" 
                                         style="width: <?= ($ai_results['resnet']['confidence_score'] * 100) ?>%">
                                        <?= number_format($ai_results['resnet']['confidence_score'] * 100, 2) ?>%
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted">Predicted Grade:</label>
                                <div>
                                    <?php if ($ai_results['resnet']['predicted_grade']): ?>
                                        <span class="badge bg-info">
                                            <?= htmlspecialchars($ai_results['resnet']['predicted_grade']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php if ($ai_results['resnet']['predicted_bacilli_count']): ?>
                        <div class="mt-2">
                            <small class="text-muted">Predicted Bacilli Count:</small>
                            <strong><?= number_format($ai_results['resnet']['predicted_bacilli_count']) ?></strong>
                        </div>
                        <?php endif; ?>
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-clock"></i> Analyzed: <?= date('M d, Y H:i', strtotime($ai_results['resnet']['analysis_datetime'])) ?>
                            | Processing Time: <?= $ai_results['resnet']['inference_time_ms'] ?>ms
                        </small>
                    </div>
                    <?php endif; ?>

                    <!-- DenseNet Results -->
                    <?php if (!empty($ai_results['densenet'])): ?>
                    <div class="mb-4">
                        <h6 class="border-bottom pb-2">
                            <i class="fas fa-brain"></i> DenseNet Model 
                            <small class="text-muted">(<?= htmlspecialchars($ai_results['densenet']['model_version']) ?>)</small>
                        </h6>
                        <div class="row">
                            <div class="col-md-4">
                                <label class="small text-muted">Prediction:</label>
                                <?php
                                $pred_color = $pred_colors[$ai_results['densenet']['prediction']] ?? 'secondary';
                                ?>
                                <div>
                                    <span class="badge bg-<?= $pred_color ?> fs-6">
                                        <?= ucfirst($ai_results['densenet']['prediction']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted">Confidence Score:</label>
                                <div class="progress" style="height: 25px;">
                                    <div class="progress-bar bg-success" role="progressbar" 
                                         style="width: <?= ($ai_results['densenet']['confidence_score'] * 100) ?>%">
                                        <?= number_format($ai_results['densenet']['confidence_score'] * 100, 2) ?>%
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="small text-muted">Predicted Grade:</label>
                                <div>
                                    <?php if ($ai_results['densenet']['predicted_grade']): ?>
                                        <span class="badge bg-info">
                                            <?= htmlspecialchars($ai_results['densenet']['predicted_grade']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php if ($ai_results['densenet']['predicted_bacilli_count']): ?>
                        <div class="mt-2">
                            <small class="text-muted">Predicted Bacilli Count:</small>
                            <strong><?= number_format($ai_results['densenet']['predicted_bacilli_count']) ?></strong>
                        </div>
                        <?php endif; ?>
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-clock"></i> Analyzed: <?= date('M d, Y H:i', strtotime($ai_results['densenet']['analysis_datetime'])) ?>
                            | Processing Time: <?= $ai_results['densenet']['inference_time_ms'] ?>ms
                        </small>
                    </div>
                    <?php endif; ?>

                    <!-- Ensemble Results -->
                    <?php if (!empty($ai_results['ensemble'])): ?>
                    <div class="alert alert-info mb-0">
                        <h6 class="alert-heading">
                            <i class="fas fa-layer-group"></i> Ensemble Prediction
                        </h6>
                        <div class="row">
                            <div class="col-md-6">
                                <strong>Final Prediction:</strong>
                                <?php
                                $pred_color = $pred_colors[$ai_results['ensemble']['prediction']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $pred_color ?> fs-6">
                                    <?= ucfirst($ai_results['ensemble']['prediction']) ?>
                                </span>
                            </div>
                            <div class="col-md-6">
                                <strong>Confidence:</strong>
                                <?= number_format($ai_results['ensemble']['confidence_score'] * 100, 2) ?>%
                            </div>
                        </div>
                        <?php if ($ai_results['ensemble']['predicted_grade']): ?>
                        <div class="mt-2">
                            <strong>Predicted Grade:</strong>
                            <span class="badge bg-primary">
                                <?= htmlspecialchars($ai_results['ensemble']['predicted_grade']) ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Processing Details -->
                    <?php 
                    $any_result = $ai_results['resnet'] ?? $ai_results['densenet'] ?? $ai_results['ensemble'] ?? null;
                    if ($any_result && ($any_result['heatmap_path'] || $any_result['annotated_image_path'])): 
                    ?>
                    <hr>
                    <div class="mt-3">
                        <h6>Additional Resources:</h6>
                        <div class="d-flex gap-2">
                            <?php if ($any_result['heatmap_path']): ?>
                            <a href="/AI_TB/<?= htmlspecialchars($any_result['heatmap_path']) ?>" 
                               target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-fire"></i> View Heatmap
                            </a>
                            <?php endif; ?>
                            <?php if ($any_result['annotated_image_path']): ?>
                            <a href="/AI_TB/<?= htmlspecialchars($any_result['annotated_image_path']) ?>" 
                               target="_blank" class="btn btn-sm btn-outline-success">
                                <i class="fas fa-image"></i> View Annotated Image
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Image Details Sidebar -->
        <div class="col-lg-4">
            <!-- File Information -->
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-file"></i> File Information</h6>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <th width="40%">File Name:</th>
                            <td><?= htmlspecialchars($image['filename']) ?></td>
                        </tr>
                        <tr>
                            <th>Format:</th>
                            <td><?= strtoupper($image['image_format']) ?></td>
                        </tr>
                        <tr>
                            <th>File Size:</th>
                            <td><?= formatFileSize($image['file_size_bytes']) ?></td>
                        </tr>
                        <tr>
                            <th>Dimensions:</th>
                            <td><?= $image['width_px'] ?> × <?= $image['height_px'] ?> px</td>
                        </tr>
                        <?php if ($image['resolution_dpi']): ?>
                        <tr>
                            <th>Resolution:</th>
                            <td><?= $image['resolution_dpi'] ?> DPI</td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- Capture Information -->
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-camera"></i> Capture Information</h6>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <th width="40%">Magnification:</th>
                            <td><strong><?= htmlspecialchars($image['magnification']) ?></strong></td>
                        </tr>
                        <?php if ($image['field_number']): ?>
                        <tr>
                            <th>Field Number:</th>
                            <td>Field #<?= $image['field_number'] ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($image['field_position']): ?>
                        <tr>
                            <th>Field Position:</th>
                            <td><?= htmlspecialchars($image['field_position']) ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- Slide Information -->
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-microscope"></i> Slide Information</h6>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <th width="40%">Slide Code:</th>
                            <td>
                                <a href="../slides/view.php?id=<?= $image['slide_id'] ?>">
                                    <?= htmlspecialchars($image['slide_code']) ?>
                                </a>
                            </td>
                        </tr>
                        <?php if ($image['lab_number']): ?>
                        <tr>
                            <th>Lab Number:</th>
                            <td><?= htmlspecialchars($image['lab_number']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th>Sample Type:</th>
                            <td><?= ucfirst(str_replace('_', ' ', $image['sample_type'])) ?></td>
                        </tr>
                        <tr>
                            <th>Staining Method:</th>
                            <td><?= ucfirst(str_replace('_', ' ', $image['staining_method'])) ?></td>
                        </tr>
                        <?php if ($image['smear_grade']): ?>
                        <tr>
                            <th>Smear Grade:</th>
                            <td>
                                <?php
                                $grade_colors = [
                                    'negative' => 'success',
                                    'scanty' => 'warning',
                                    '1+' => 'info',
                                    '2+' => 'primary',
                                    '3+' => 'danger'
                                ];
                                $grade_color = $grade_colors[$image['smear_grade']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $grade_color ?>">
                                    <?= htmlspecialchars($image['smear_grade']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($image['collection_date']): ?>
                        <tr>
                            <th>Collection Date:</th>
                            <td><?= date('M d, Y', strtotime($image['collection_date'])) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($image['staining_date']): ?>
                        <tr>
                            <th>Staining Date:</th>
                            <td><?= date('M d, Y', strtotime($image['staining_date'])) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th>Slide Status:</th>
                            <td>
                                <?php
                                $status_colors_slide = [
                                    'pending' => 'secondary',
                                    'digitized' => 'info',
                                    'analyzed' => 'primary',
                                    'reviewed' => 'warning',
                                    'adjudicated' => 'success',
                                    'excluded' => 'danger'
                                ];
                                $slide_status_color = $status_colors_slide[$image['slide_status']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $slide_status_color ?>">
                                    <?= ucfirst($image['slide_status']) ?>
                                </span>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Patient Information -->
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-user"></i> Patient Information</h6>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <th width="40%">Patient Number:</th>
                            <td><?= htmlspecialchars($image['patient_number']) ?></td>
                        </tr>
                        <tr>
                            <th>Name:</th>
                            <td><?= htmlspecialchars($image['first_name'] . ' ' . $image['surname']) ?></td>
                        </tr>
                        <tr>
                            <th>Age:</th>
                            <td><?= $image['age'] ?> years</td>
                        </tr>
                        <tr>
                            <th>Gender:</th>
                            <td><?= ucfirst($image['gender']) ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Upload Information -->
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-info-circle"></i> Upload Information</h6>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <th width="40%">Uploaded By:</th>
                            <td><?= htmlspecialchars($image['uploaded_by_name']) ?></td>
                        </tr>
                        <tr>
                            <th>Uploaded:</th>
                            <td><?= date('M d, Y H:i', strtotime($image['uploaded_at'])) ?></td>
                        </tr>
                        <tr>
                            <th>Last Updated:</th>
                            <td><?= date('M d, Y H:i', strtotime($image['updated_at'])) ?></td>
                        </tr>
                    </table>
                    
                    <?php if ($image['notes']): ?>
                    <hr>
                    <p class="small mb-0">
                        <strong>Notes:</strong><br>
                        <?= nl2br(htmlspecialchars($image['notes'])) ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-grid gap-2">
                <?php if (hasPermission('images', 'quality_check') && $image['status'] == 'uploaded'): ?>
                <a href="quality-check.php?id=<?= $image_id ?>" class="btn btn-info">
                    <i class="fas fa-check-circle"></i> Quality Check
                </a>
                <?php endif; ?>
                
                <?php if (hasPermission('images', 'approve') && $image['status'] == 'quality_checked'): ?>
                <a href="approve.php?id=<?= $image_id ?>" class="btn btn-success">
                    <i class="fas fa-user-check"></i> Approve for AI
                </a>
                <?php endif; ?>
                
                <a href="/AI_TB/<?= htmlspecialchars($image['filepath']) ?>" 
                   download class="btn btn-primary">
                    <i class="fas fa-download"></i> Download Image
                </a>
            </div>
        </div>
    </div>
</div>

<?php 
// Helper function if not in functions.php
if (!function_exists('formatFileSize')) {
    function formatFileSize($bytes) {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' bytes';
        }
    }
}

require_once '../../includes/footer.php'; 
?>