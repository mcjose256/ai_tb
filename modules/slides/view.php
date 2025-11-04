<?php
/**
 * View TB Slide Details - TB AI Validation Study
 * Comprehensive slide information and workflow tracking
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "View Slide Details";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

$slide_id = intval(get('id'));

if (empty($slide_id)) {
    redirect('list.php');
}

// Fetch slide with patient information
$sql = "SELECT 
            s.*,
            p.patient_number,
            p.first_name,
            p.surname,
            p.date_of_birth,
            p.age,
            p.gender,
            p.sex,
            p.hiv_status,
            p.diabetes,
            p.smoking_status,
            p.previous_tb,
            p.contact_number,
            p.district,
            p.village,
            p.hospital,
            p.unit,
            p.ward,
            CONCAT(p.first_name, ' ', p.surname) as patient_name,
            creator.username as created_by_name
        FROM slides s
        LEFT JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN users creator ON s.created_by = creator.user_id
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

// Fetch associated images
$images_sql = "SELECT * FROM images WHERE slide_id = ? ORDER BY field_number, uploaded_at";
$images_stmt = $conn->prepare($images_sql);
$images_stmt->bind_param("i", $slide_id);
$images_stmt->execute();
$images = $images_stmt->get_result();

// Fetch microscopy results
$readings_sql = "SELECT 
                    mr.*,
                    u.username as microscopist_name
                FROM microscopy_results mr
                LEFT JOIN users u ON mr.microscopist_id = u.user_id
                WHERE mr.slide_id = ?
                ORDER BY mr.reviewed_at DESC";
$readings_stmt = $conn->prepare($readings_sql);
$readings_stmt->bind_param("i", $slide_id);
$readings_stmt->execute();
$readings = $readings_stmt->get_result();

// Fetch AI results
$ai_sql = "SELECT 
                ar.*,
                u.username as analyzed_by_name
            FROM ai_results ar
            LEFT JOIN users u ON ar.analyzed_by = u.user_id
            WHERE ar.slide_id = ?
            ORDER BY ar.analysis_datetime DESC";
$ai_stmt = $conn->prepare($ai_sql);
$ai_stmt->bind_param("i", $slide_id);
$ai_stmt->execute();
$ai_results = $ai_stmt->get_result();

// Check for adjudication
$adjudication_sql = "SELECT 
                        a.*,
                        u.username as expert_name
                    FROM adjudication_results a
                    LEFT JOIN users u ON a.expert_id = u.user_id
                    WHERE a.slide_id = ?
                    ORDER BY a.adjudicated_at DESC
                    LIMIT 1";
$adj_stmt = $conn->prepare($adjudication_sql);
$adj_stmt->bind_param("i", $slide_id);
$adj_stmt->execute();
$adjudication = $adj_stmt->get_result()->fetch_assoc();

include '../../includes/header.php';
include '../../includes/navigation.php';
?>

<div class="container-fluid mt-4">
    <!-- Header with Actions -->
    <div class="row mb-3">
        <div class="col-md-8">
            <h2>
                <i class="fas fa-microscope"></i> 
                <?= htmlspecialchars($slide['slide_code']) ?>
            </h2>
            <p class="text-muted mb-0">
                Registered on <?= date('d M Y', strtotime($slide['created_at'])) ?>
                <?php if ($slide['created_by_name']): ?>
                    by <?= htmlspecialchars($slide['created_by_name']) ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <a href="list.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a>
            <?php if (hasPermission('slides', 'update')): ?>
                <a href="edit.php?id=<?= $slide_id ?>" class="btn btn-warning">
                    <i class="fas fa-edit"></i> Edit
                </a>
            <?php endif; ?>
            <?php if (hasPermission('slides', 'delete')): ?>
                <a href="delete.php?id=<?= $slide_id ?>" 
                   class="btn btn-danger" 
                   onclick="return confirm('Are you sure you want to archive this slide?')">
                    <i class="fas fa-trash"></i> Archive
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Alert -->
    <?php if ($slide['status'] == 'excluded'): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Excluded from Study:</strong> 
            <?= htmlspecialchars($slide['exclusion_reason'] ?? 'No reason provided') ?>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Left Column: Slide & Patient Info -->
        <div class="col-md-6">
            <!-- Slide Information Card -->
            <div class="card mb-3">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-vial"></i> Slide Information</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="40%">Slide Code:</th>
                            <td><strong><?= htmlspecialchars($slide['slide_code']) ?></strong></td>
                        </tr>
                        <tr>
                            <th>Lab Number:</th>
                            <td><?= htmlspecialchars($slide['lab_number'] ?? 'N/A') ?></td>
                        </tr>
                        <tr>
                            <th>Collection Date:</th>
                            <td><?= date('d M Y', strtotime($slide['collection_date'])) ?></td>
                        </tr>
                        <tr>
                            <th>Staining Date:</th>
                            <td>
                                <?= $slide['staining_date'] ? date('d M Y', strtotime($slide['staining_date'])) : 'Not stained yet' ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Sample Type:</th>
                            <td>
                                <?php
                                $sample_icons = [
                                    'sputum' => 'fas fa-lungs',
                                    'induced_sputum' => 'fas fa-wind',
                                    'gastric_aspirate' => 'fas fa-stomach',
                                    'other' => 'fas fa-vial'
                                ];
                                $icon = $sample_icons[$slide['sample_type']] ?? 'fas fa-vial';
                                ?>
                                <i class="<?= $icon ?>"></i>
                                <?= ucwords(str_replace('_', ' ', $slide['sample_type'])) ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Sample Quality:</th>
                            <td>
                                <?php
                                $quality_badges = [
                                    'excellent' => 'success',
                                    'good' => 'success',
                                    'fair' => 'warning',
                                    'poor' => 'danger'
                                ];
                                $badge = $quality_badges[$slide['sample_quality']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $badge ?>">
                                    <?= ucfirst($slide['sample_quality']) ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th>Staining Method:</th>
                            <td>
                                <?php
                                $staining_names = [
                                    'ziehl_neelsen' => 'Ziehl-Neelsen (ZN)',
                                    'auramine' => 'Auramine-Rhodamine',
                                    'other' => 'Other'
                                ];
                                echo $staining_names[$slide['staining_method']] ?? 'Unknown';
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Staining Quality:</th>
                            <td>
                                <?php if ($slide['staining_quality']): ?>
                                    <?php
                                    $stain_quality_badge = [
                                        'excellent' => 'success',
                                        'good' => 'success',
                                        'fair' => 'warning',
                                        'poor' => 'danger'
                                    ];
                                    $badge = $stain_quality_badge[$slide['staining_quality']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?= $badge ?>">
                                        <?= ucfirst($slide['staining_quality']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">Not assessed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Smear Grade:</th>
                            <td>
                                <?php if ($slide['smear_grade']): ?>
                                    <?php
                                    $grade_badges = [
                                        'negative' => 'secondary',
                                        'scanty' => 'info',
                                        '1+' => 'warning',
                                        '2+' => 'danger',
                                        '3+' => 'danger'
                                    ];
                                    $badge = $grade_badges[$slide['smear_grade']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?= $badge ?>">
                                        <?= htmlspecialchars($slide['smear_grade']) ?>
                                    </span>
                                    <?php if ($slide['bacilli_count']): ?>
                                        <small class="text-muted">
                                            (<?= number_format($slide['bacilli_count']) ?> AFB)
                                        </small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">Not graded</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Status:</th>
                            <td>
                                <?php
                                $status_badges = [
                                    'pending' => 'secondary',
                                    'digitized' => 'info',
                                    'analyzed' => 'primary',
                                    'reviewed' => 'warning',
                                    'adjudicated' => 'success',
                                    'excluded' => 'danger'
                                ];
                                $badge = $status_badges[$slide['status']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $badge ?>">
                                    <?= ucfirst($slide['status']) ?>
                                </span>
                            </td>
                        </tr>
                    </table>

                    <?php if ($slide['technician_notes']): ?>
                        <hr>
                        <h6><i class="fas fa-clipboard"></i> Technician Notes:</h6>
                        <p class="text-muted mb-0">
                            <?= nl2br(htmlspecialchars($slide['technician_notes'])) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($slide['notes']): ?>
                        <hr>
                        <h6><i class="fas fa-sticky-note"></i> Additional Notes:</h6>
                        <p class="text-muted mb-0">
                            <?= nl2br(htmlspecialchars($slide['notes'])) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Patient Information Card -->
            <div class="card mb-3">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-user"></i> Patient Information</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="40%">Patient Number:</th>
                            <td>
                                <a href="../patients/view.php?id=<?= $slide['patient_id'] ?>">
                                    <?= htmlspecialchars($slide['patient_number']) ?>
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <th>Name:</th>
                            <td><?= htmlspecialchars($slide['patient_name']) ?></td>
                        </tr>
                        <tr>
                            <th>Age / Sex:</th>
                            <td>
                                <?= $slide['age'] ?> years, 
                                <?= ucfirst($slide['sex'] ?? $slide['gender']) ?>
                            </td>
                        </tr>
                        <tr>
                            <th>HIV Status:</th>
                            <td>
                                <?php
                                $hiv_badges = [
                                    'positive' => 'danger',
                                    'negative' => 'success',
                                    'unknown' => 'secondary'
                                ];
                                $badge = $hiv_badges[$slide['hiv_status']] ?? 'secondary';
                                ?>
                                <span class="badge bg-<?= $badge ?>">
                                    <?= ucfirst($slide['hiv_status']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php if ($slide['diabetes']): ?>
                        <tr>
                            <th>Diabetes:</th>
                            <td><span class="badge bg-warning">Yes</span></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($slide['previous_tb']): ?>
                        <tr>
                            <th>Previous TB:</th>
                            <td><span class="badge bg-warning">Yes</span></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($slide['smoking_status'] != 'never'): ?>
                        <tr>
                            <th>Smoking Status:</th>
                            <td><?= ucfirst($slide['smoking_status']) ?> smoker</td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th>Location:</th>
                            <td>
                                <?= htmlspecialchars($slide['village'] ?? '') ?>
                                <?= $slide['district'] ? ', ' . htmlspecialchars($slide['district']) : '' ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Hospital Unit:</th>
                            <td>
                                <?= htmlspecialchars($slide['hospital'] ?? 'MRRH') ?>
                                <?= $slide['unit'] ? ' - ' . htmlspecialchars($slide['unit']) : '' ?>
                            </td>
                        </tr>
                        <?php if ($slide['contact_number']): ?>
                        <tr>
                            <th>Contact:</th>
                            <td><?= htmlspecialchars($slide['contact_number']) ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

        <!-- Right Column: Images, Readings, AI Results -->
        <div class="col-md-6">
            <!-- Images Card -->
            <div class="card mb-3">
                <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-images"></i> Digitized Images (<?= $images->num_rows ?>)</h5>
                    <?php if (hasPermission('images', 'create')): ?>
                        <a href="../images/upload.php?slide_id=<?= $slide_id ?>" class="btn btn-sm btn-light">
                            <i class="fas fa-upload"></i> Upload
                        </a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($images->num_rows > 0): ?>
                        <div class="row g-2">
                            <?php while ($image = $images->fetch_assoc()): ?>
                                <div class="col-4">
                                    <div class="card">
                                        <?php if ($image['thumbnail_path']): ?>
                                            <img src="<?= htmlspecialchars($image['thumbnail_path']) ?>" 
                                                 class="card-img-top" 
                                                 alt="Field <?= $image['field_number'] ?>">
                                        <?php else: ?>
                                            <div class="card-img-top bg-light text-center py-4">
                                                <i class="fas fa-image fa-2x text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="card-body p-2">
                                            <small class="d-block">
                                                <strong>Field <?= $image['field_number'] ?? 'N/A' ?></strong>
                                            </small>
                                            <small class="text-muted">
                                                <?= $image['overall_quality'] ? ucfirst($image['overall_quality']) : 'Not assessed' ?>
                                            </small>
                                            <?php if ($image['artifacts_detected']): ?>
                                                <span class="badge bg-warning" style="font-size: 0.65rem;">
                                                    Artifacts
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">
                            <i class="fas fa-info-circle"></i> No images uploaded yet.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Microscopy Results Card -->
            <div class="card mb-3">
                <div class="card-header bg-warning d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-microscope"></i> Microscopy Results (<?= $readings->num_rows ?>)</h5>
                    <?php if (hasPermission('microscopy', 'create')): ?>
                        <a href="../microscopy/entry-form.php?slide_id=<?= $slide_id ?>" class="btn btn-sm btn-dark">
                            <i class="fas fa-plus"></i> Add Result
                        </a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($readings->num_rows > 0): ?>
                        <?php while ($reading = $readings->fetch_assoc()): ?>
                            <div class="border-bottom pb-2 mb-2">
                                <div class="d-flex justify-content-between">
                                    <strong>Microscopy #<?= $reading['microscopy_id'] ?></strong>
                                    <span class="badge bg-<?= $reading['result'] == 'positive' ? 'danger' : ($reading['result'] == 'negative' ? 'success' : 'warning') ?>">
                                        <?= ucfirst($reading['result']) ?>
                                    </span>
                                </div>
                                <small class="text-muted">
                                    By: <?= htmlspecialchars($reading['microscopist_name'] ?? 'Unknown') ?><br>
                                    Date: <?= date('d M Y H:i', strtotime($reading['reviewed_at'])) ?><br>
                                    Grade: <strong><?= htmlspecialchars($reading['smear_grade'] ?? 'N/A') ?></strong>
                                    <?php if ($reading['bacilli_count']): ?>
                                        (<?= number_format($reading['bacilli_count']) ?> AFB/<?= $reading['fields_examined'] ?? 100 ?> fields)
                                    <?php endif; ?>
                                    <?php if ($reading['confidence_level']): ?>
                                        <br>Confidence: <?= ucfirst($reading['confidence_level']) ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">
                            <i class="fas fa-info-circle"></i> No microscopy results yet.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- AI Results Card -->
            <div class="card mb-3">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-robot"></i> AI Analysis (<?= $ai_results->num_rows ?>)</h5>
                    <?php if (hasPermission('ai_analysis', 'create')): ?>
                        <a href="../ai_analysis/run.php?slide_id=<?= $slide_id ?>" class="btn btn-sm btn-light">
                            <i class="fas fa-play"></i> Run AI
                        </a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($ai_results->num_rows > 0): ?>
                        <?php while ($ai = $ai_results->fetch_assoc()): ?>
                            <div class="border-bottom pb-2 mb-2">
                                <div class="d-flex justify-content-between">
                                    <strong><?= htmlspecialchars($ai['model_name']) ?> (v<?= htmlspecialchars($ai['model_version']) ?>)</strong>
                                    <span class="badge bg-<?= $ai['prediction'] == 'positive' ? 'danger' : ($ai['prediction'] == 'negative' ? 'success' : 'warning') ?>">
                                        <?= ucfirst($ai['prediction']) ?>
                                    </span>
                                </div>
                                <small class="text-muted">
                                    Confidence: <?= number_format($ai['confidence_score'] * 100, 2) ?>%<br>
                                    Date: <?= date('d M Y H:i', strtotime($ai['analysis_datetime'])) ?><br>
                                    <?php if ($ai['predicted_grade']): ?>
                                        Grade: <strong><?= htmlspecialchars($ai['predicted_grade']) ?></strong>
                                        <?php if ($ai['predicted_bacilli_count']): ?>
                                            (<?= number_format($ai['predicted_bacilli_count']) ?> AFB predicted)
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($ai['inference_time_ms']): ?>
                                        <br>Processing: <?= number_format($ai['inference_time_ms']) ?>ms
                                    <?php endif; ?>
                                </small>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center mb-0">
                            <i class="fas fa-info-circle"></i> No AI analysis yet.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Adjudication Card (if exists) -->
            <?php if ($adjudication): ?>
            <div class="card mb-3">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-gavel"></i> Expert Adjudication</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm table-borderless">
                        <tr>
                            <th width="40%">Final Result:</th>
                            <td>
                                <span class="badge bg-<?= $adjudication['final_result'] == 'positive' ? 'danger' : ($adjudication['final_result'] == 'negative' ? 'success' : 'warning') ?>">
                                    <?= ucfirst($adjudication['final_result']) ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th>Final Grade:</th>
                            <td><strong><?= htmlspecialchars($adjudication['final_grade'] ?? 'N/A') ?></strong></td>
                        </tr>
                        <?php if ($adjudication['final_bacilli_count']): ?>
                        <tr>
                            <th>Bacilli Count:</th>
                            <td><?= number_format($adjudication['final_bacilli_count']) ?> AFB</td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th>Expert:</th>
                            <td><?= htmlspecialchars($adjudication['expert_name'] ?? 'Unknown') ?></td>
                        </tr>
                        <tr>
                            <th>Date:</th>
                            <td><?= date('d M Y H:i', strtotime($adjudication['adjudicated_at'])) ?></td>
                        </tr>
                        <tr>
                            <th>Reason:</th>
                            <td><?= ucwords(str_replace('_', ' ', $adjudication['reason'])) ?></td>
                        </tr>
                        <?php if ($adjudication['agreement_with_ai']): ?>
                        <tr>
                            <th>Agreement with AI:</th>
                            <td>
                                <span class="badge bg-<?= $adjudication['agreement_with_ai'] == 'agree' ? 'success' : 'warning' ?>">
                                    <?= ucfirst($adjudication['agreement_with_ai']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($adjudication['agreement_with_microscopy']): ?>
                        <tr>
                            <th>Agreement with Microscopy:</th>
                            <td>
                                <span class="badge bg-<?= $adjudication['agreement_with_microscopy'] == 'agree' ? 'success' : 'warning' ?>">
                                    <?= ucfirst($adjudication['agreement_with_microscopy']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($adjudication['expert_confidence']): ?>
                        <tr>
                            <th>Expert Confidence:</th>
                            <td><?= ucfirst($adjudication['expert_confidence']) ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                    <?php if ($adjudication['expert_comments']): ?>
                        <hr>
                        <p class="mb-0"><strong>Expert Comments:</strong><br>
                        <?= nl2br(htmlspecialchars($adjudication['expert_comments'])) ?></p>
                    <?php endif; ?>
                    <?php if ($adjudication['discrepancy_reason']): ?>
                        <hr>
                        <p class="mb-0"><strong>Discrepancy Reason:</strong><br>
                        <?= nl2br(htmlspecialchars($adjudication['discrepancy_reason'])) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Audit Trail -->
    <div class="card mt-3">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-history"></i> Audit Trail</h5>
        </div>
        <div class="card-body">
            <small class="text-muted">
                <strong>Created:</strong> <?= date('d M Y H:i:s', strtotime($slide['created_at'])) ?>
                <?php if ($slide['created_by_name']): ?>
                    by <?= htmlspecialchars($slide['created_by_name']) ?>
                <?php endif; ?>
                <br>
                <strong>Last Updated:</strong> <?= date('d M Y H:i:s', strtotime($slide['updated_at'])) ?>
            </small>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>