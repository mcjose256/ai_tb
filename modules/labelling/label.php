<?php
/**
 * TB AI Platform - Image Labeling Interface
 * FIXED VERSION - Corrected buttons and image path issues
 * 
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "Label TB Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('labelling', 'create')) {
    $_SESSION['error'] = "You don't have permission to label images.";
    header("Location: ../dashboard/");
    exit;
}

$user_id = $_SESSION['user_id'];
$image_id = isset($_GET['id']) ? intval($_GET['id']) : null;

// If specific image requested
if ($image_id) {
    $stmt = $conn->prepare("
        SELECT 
            i.image_id,
            i.filepath,
            i.field_number,
            i.magnification,
            s.slide_id,
            s.slide_code,
            s.sample_type,
            p.patient_number,
            p.age,
            p.gender,
            l.label_id,
            l.verification_status as label_status
        FROM images i
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN labels l ON i.image_id = l.image_id
        WHERE i.image_id = ?
    ");
    $stmt->bind_param("i", $image_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $image = $result->fetch_assoc();
    $stmt->close();
    
    if (!$image) {
        $_SESSION['error'] = "Image not found.";
        header("Location: my-labels.php");
        exit;
    }
    
    // Check if already labeled
    if ($image['label_id'] && $image['label_status'] != 'rejected') {
        $_SESSION['warning'] = "This image is already labeled. Status: " . $image['label_status'];
    }
} else {
    // Get next unlabeled image
    $stmt = $conn->prepare("
        SELECT 
            i.image_id,
            i.filepath,
            i.field_number,
            i.magnification,
            s.slide_id,
            s.slide_code,
            s.sample_type,
            p.patient_number
        FROM images i
        JOIN slides s ON i.slide_id = s.slide_id
        JOIN patients p ON s.patient_id = p.patient_id
        LEFT JOIN labels l ON i.image_id = l.image_id
        WHERE l.label_id IS NULL
        ORDER BY i.uploaded_at ASC
        LIMIT 1
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $image = $result->fetch_assoc();
    $stmt->close();
    
    if (!$image) {
        $_SESSION['info'] = "No more unlabeled images available!";
        header("Location: my-labels.php");
        exit;
    }
    
    $image_id = $image['image_id'];
}

// Get labeling statistics
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_images,
        SUM(CASE WHEN l.label_id IS NOT NULL THEN 1 ELSE 0 END) as labeled_images,
        SUM(CASE WHEN l.verification_status = 'pending' THEN 1 ELSE 0 END) as pending_review,
        SUM(CASE WHEN l.verification_status = 'approved' THEN 1 ELSE 0 END) as approved_images
    FROM images i
    LEFT JOIN labels l ON i.image_id = l.image_id
");
$stmt->execute();
$result = $stmt->get_result();
$stats = $result->fetch_assoc();
$stmt->close();

$progress_percent = $stats['total_images'] > 0 
    ? round(($stats['labeled_images'] / $stats['total_images']) * 100, 1) 
    : 0;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $label = sanitize($_POST['afb_detected']); // positive/negative
    $grade = isset($_POST['afb_grade']) ? sanitize($_POST['afb_grade']) : 'negative';
    $image_quality = sanitize($_POST['image_quality']); // good/fair/poor
    $labeling_confidence = sanitize($_POST['labeling_confidence']); // high/medium/low
    $bacilli_count = isset($_POST['bacilli_count']) ? intval($_POST['bacilli_count']) : null;
    $notes = isset($_POST['notes']) ? sanitize($_POST['notes']) : '';
    $action = sanitize($_POST['action']); // 'save_draft', 'submit_review', or 'save_and_next'
    
    // Map action to verification_status
    if ($action === 'submit_review' || $action === 'save_and_next') {
        $verification_status = 'pending';
    } else {
        $verification_status = 'needs_review'; // Save as draft
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Check if label exists for this image
        $check_stmt = $conn->prepare("SELECT label_id FROM labels WHERE image_id = ?");
        $check_stmt->bind_param("i", $image_id);
        $check_stmt->execute();
        $existing_result = $check_stmt->get_result();
        $existing = $existing_result->fetch_assoc();
        $check_stmt->close();
        
        if ($existing) {
            // Update existing label
            $stmt = $conn->prepare("
                UPDATE labels
                SET label = ?,
                    grade = ?,
                    image_quality = ?,
                    labeling_confidence = ?,
                    bacilli_count = ?,
                    labeling_notes = ?,
                    verification_status = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE label_id = ?
            ");
            $stmt->bind_param("ssssissi", 
                $label, $grade, $image_quality, $labeling_confidence,
                $bacilli_count, $notes, $verification_status, $existing['label_id']
            );
            $stmt->execute();
            $stmt->close();
        } else {
            // Insert new label
            $stmt = $conn->prepare("
                INSERT INTO labels (
                    image_id, label, grade, image_quality, labeling_confidence,
                    bacilli_count, labeling_notes, labeled_by, verification_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("issssisis",
                $image_id, $label, $grade, $image_quality, $labeling_confidence,
                $bacilli_count, $notes, $user_id, $verification_status
            );
            $stmt->execute();
            $stmt->close();
        }
        
        $conn->commit();
        
        // Set success message based on action
        if ($action === 'save_and_next') {
            $_SESSION['success'] = "Label submitted successfully!";
            header("Location: label.php"); // Load next image
            exit;
        } elseif ($action === 'submit_review') {
            $_SESSION['success'] = "Label submitted for review successfully!";
            header("Location: my-labels.php");
            exit;
        } else {
            $_SESSION['success'] = "Label saved as draft.";
            header("Location: my-labels.php");
            exit;
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error saving label: " . $e->getMessage();
    }
}

require_once '../../includes/header.php';
?>

<style>
.image-container {
    position: relative;
    background: #000;
    border-radius: 8px;
    overflow: hidden;
    max-height: 600px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.image-container img {
    max-width: 100%;
    max-height: 600px;
    object-fit: contain;
    transition: transform 0.3s ease;
    cursor: move;
}

.zoom-controls {
    position: absolute;
    top: 10px;
    right: 10px;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.zoom-controls button {
    background: rgba(0,0,0,0.7);
    color: white;
    border: none;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    cursor: pointer;
    font-size: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

.zoom-controls button:hover {
    background: rgba(0,0,0,0.9);
    transform: scale(1.1);
}

.progress-bar-container {
    background: #e9ecef;
    border-radius: 10px;
    height: 30px;
    margin-bottom: 20px;
    overflow: hidden;
}

.progress-bar {
    height: 100%;
    background: linear-gradient(90deg, #007bff, #0056b3);
    transition: width 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
    font-size: 14px;
}

.form-section {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
    border: 2px solid #dee2e6;
}

.form-section h5 {
    color: #495057;
    margin-bottom: 15px;
    font-weight: 600;
}

.quality-selector {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}

.quality-option {
    position: relative;
}

.quality-option input[type="radio"] {
    position: absolute;
    opacity: 0;
}

.quality-option label {
    display: block;
    padding: 15px;
    background: white;
    border: 2px solid #dee2e6;
    border-radius: 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 500;
}

.quality-option label i {
    font-size: 2rem;
    margin-bottom: 8px;
    display: block;
}

.quality-option input[type="radio"]:checked + label {
    background: #007bff;
    color: white;
    border-color: #007bff;
    transform: scale(1.05);
}

.quality-option label:hover {
    border-color: #007bff;
    box-shadow: 0 4px 8px rgba(0,123,255,0.2);
}

.grade-selector {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 10px;
}

.grade-option {
    position: relative;
}

.grade-option input[type="radio"] {
    position: absolute;
    opacity: 0;
}

.grade-option label {
    display: block;
    padding: 12px 8px;
    background: white;
    border: 2px solid #dee2e6;
    border-radius: 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 600;
    font-size: 0.9rem;
}

.grade-option label small {
    display: block;
    font-size: 0.7rem;
    font-weight: normal;
    margin-top: 4px;
    color: #6c757d;
}

.grade-option input[type="radio"]:checked + label {
    background: #dc3545;
    color: white;
    border-color: #dc3545;
    transform: scale(1.05);
}

.grade-option input[type="radio"]:checked + label small {
    color: rgba(255,255,255,0.9);
}

.action-buttons {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    margin-top: 20px;
}

.action-buttons button {
    padding: 15px;
    font-size: 16px;
    font-weight: 600;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-draft {
    background: #6c757d;
    color: white;
}

.btn-draft:hover {
    background: #5a6268;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

.btn-submit {
    background: #28a745;
    color: white;
}

.btn-submit:hover {
    background: #218838;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(40,167,69,0.3);
}

.btn-next {
    background: #007bff;
    color: white;
}

.btn-next:hover {
    background: #0056b3;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,123,255,0.3);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 20px;
}

.stat-box {
    background: white;
    padding: 15px;
    border-radius: 8px;
    border: 2px solid #dee2e6;
    text-align: center;
}

.stat-number {
    font-size: 2rem;
    font-weight: bold;
    color: #007bff;
}

.stat-label {
    font-size: 0.9rem;
    color: #6c757d;
    margin-top: 5px;
}

@media (max-width: 768px) {
    .quality-selector,
    .grade-selector {
        grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    }
    
    .action-buttons {
        grid-template-columns: 1fr;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>

<div class="container-fluid mt-4">
    
    <!-- Progress Bar -->
    <div class="progress-bar-container">
        <div class="progress-bar" style="width: <?php echo $progress_percent; ?>%">
            <?php echo $progress_percent; ?>% Complete (<?php echo $stats['labeled_images']; ?> / <?php echo $stats['total_images']; ?>)
        </div>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-box">
            <div class="stat-number"><?php echo $stats['total_images']; ?></div>
            <div class="stat-label">Total Images</div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?php echo $stats['labeled_images']; ?></div>
            <div class="stat-label">Labeled</div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?php echo $stats['pending_review']; ?></div>
            <div class="stat-label">Pending Review</div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?php echo $stats['approved_images']; ?></div>
            <div class="stat-label">Approved</div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="row">
        
        <!-- Image Display -->
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-microscope"></i> 
                        Image: <?php echo htmlspecialchars($image['slide_code']); ?> - Field <?php echo $image['field_number']; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <div class="image-container" id="imageContainer">
                        <?php
                        // Construct full image path - FIXED
                        $base_path = '../../uploads/slides/originals/';
                        $full_image_path = $base_path . basename($image['filepath']);
                        ?>
                        <img src="<?php echo htmlspecialchars($full_image_path); ?>" 
                             alt="Slide Image" 
                             id="slideImage"
                             onerror="this.src='../../assets/images/no-image.png'; this.onerror=null;">
                        <div class="zoom-controls">
                            <button onclick="zoomIn()" title="Zoom In">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button onclick="zoomOut()" title="Zoom Out">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button onclick="resetZoom()" title="Reset">
                                <i class="fas fa-redo"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row small text-muted">
                        <div class="col-md-6">
                            <p><strong>Patient:</strong> <?php echo htmlspecialchars($image['patient_number']); ?></p>
                            <p><strong>Slide:</strong> <?php echo htmlspecialchars($image['slide_code']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Sample Type:</strong> <?php echo htmlspecialchars($image['sample_type']); ?></p>
                            <p><strong>Magnification:</strong> <?php echo htmlspecialchars($image['magnification']); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Labeling Form -->
        <div class="col-lg-5">
            <form method="POST" action="" id="labelForm">
                
                <!-- AFB Detection Section -->
                <div class="form-section">
                    <h5><i class="fas fa-bacteria"></i> AFB Detection</h5>
                    
                    <label class="font-weight-bold">AFB Detected?</label>
                    <div class="quality-selector mb-3">
                        <div class="quality-option">
                            <input type="radio" name="afb_detected" id="afb_positive" value="positive" required>
                            <label for="afb_positive">
                                <i class="fas fa-check-circle"></i><br>
                                Positive
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="afb_detected" id="afb_negative" value="negative" required>
                            <label for="afb_negative">
                                <i class="fas fa-times-circle"></i><br>
                                Negative
                            </label>
                        </div>
                    </div>

                    <div id="gradeSection" style="display: none;">
                        <label class="font-weight-bold">AFB Grade (WHO/IUATLD)</label>
                        <div class="grade-selector mb-3">
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_neg" value="negative">
                                <label for="grade_neg">Negative</label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_scanty" value="scanty">
                                <label for="grade_scanty">Scanty<br><small>(1-9 AFB)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_1plus" value="1+">
                                <label for="grade_1plus">1+<br><small>(10-99 AFB)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_2plus" value="2+">
                                <label for="grade_2plus">2+<br><small>(1-10/field)</small></label>
                            </div>
                            <div class="grade-option">
                                <input type="radio" name="afb_grade" id="grade_3plus" value="3+">
                                <label for="grade_3plus">3+<br><small>(>10/field)</small></label>
                            </div>
                        </div>
                        
                        <label class="font-weight-bold">Bacilli Count (Optional)</label>
                        <input type="number" class="form-control" name="bacilli_count" min="0" 
                               placeholder="Enter actual bacilli count if available">
                    </div>
                </div>

                <!-- Image Quality Section -->
                <div class="form-section">
                    <h5><i class="fas fa-star"></i> Image Quality Assessment</h5>
                    <div class="quality-selector">
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_good" value="good" required>
                            <label for="quality_good">
                                <i class="fas fa-smile"></i><br>
                                Good
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_fair" value="fair" required>
                            <label for="quality_fair">
                                <i class="fas fa-meh"></i><br>
                                Fair
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="image_quality" id="quality_poor" value="poor" required>
                            <label for="quality_poor">
                                <i class="fas fa-frown"></i><br>
                                Poor
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Labeling Confidence Section -->
                <div class="form-section">
                    <h5><i class="fas fa-tachometer-alt"></i> Labeling Confidence</h5>
                    <div class="quality-selector">
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_high" value="high" required>
                            <label for="conf_high">
                                <i class="fas fa-check-double"></i><br>
                                High
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_medium" value="medium" required>
                            <label for="conf_medium">
                                <i class="fas fa-check"></i><br>
                                Medium
                            </label>
                        </div>
                        <div class="quality-option">
                            <input type="radio" name="labeling_confidence" id="conf_low" value="low" required>
                            <label for="conf_low">
                                <i class="fas fa-question"></i><br>
                                Low
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Notes Section -->
                <div class="form-section">
                    <h5><i class="fas fa-comment"></i> Notes (Optional)</h5>
                    <textarea class="form-control" name="notes" rows="3" 
                              placeholder="Additional observations or comments..."></textarea>
                </div>

                <!-- Action Buttons - FIXED -->
                <div class="action-buttons">
                    <button type="submit" name="action" value="save_draft" class="btn-draft">
                        <i class="fas fa-save"></i> Save Draft
                    </button>
                    <button type="submit" name="action" value="submit_review" class="btn-submit">
                        <i class="fas fa-paper-plane"></i> Submit for Review
                    </button>
                    <button type="submit" name="action" value="save_and_next" class="btn-next">
                        <i class="fas fa-forward"></i> Save & Next
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
// Zoom functionality
let zoomLevel = 1;
const slideImage = document.getElementById('slideImage');

function zoomIn() {
    zoomLevel = Math.min(zoomLevel + 0.5, 3);
    slideImage.style.transform = `scale(${zoomLevel})`;
}

function zoomOut() {
    zoomLevel = Math.max(zoomLevel - 0.5, 1);
    slideImage.style.transform = `scale(${zoomLevel})`;
}

function resetZoom() {
    zoomLevel = 1;
    slideImage.style.transform = `scale(1)`;
}

// Toggle grade section based on AFB detection
document.querySelectorAll('input[name="afb_detected"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const gradeSection = document.getElementById('gradeSection');
        if (this.value === 'positive') {
            gradeSection.style.display = 'block';
            // Make grade required
            document.querySelectorAll('input[name="afb_grade"]').forEach(r => r.required = true);
        } else {
            gradeSection.style.display = 'none';
            // Set to negative and make not required
            document.getElementById('grade_neg').checked = true;
            document.querySelectorAll('input[name="afb_grade"]').forEach(r => r.required = false);
        }
    });
});

// Form validation
document.getElementById('labelForm').addEventListener('submit', function(e) {
    const afbDetected = document.querySelector('input[name="afb_detected"]:checked');
    const imageQuality = document.querySelector('input[name="image_quality"]:checked');
    const confidence = document.querySelector('input[name="labeling_confidence"]:checked');
    
    if (!afbDetected) {
        e.preventDefault();
        alert('Please select whether AFB is detected.');
        return false;
    }
    
    if (!imageQuality) {
        e.preventDefault();
        alert('Please rate the image quality.');
        return false;
    }
    
    if (!confidence) {
        e.preventDefault();
        alert('Please select your labeling confidence level.');
        return false;
    }
    
    if (afbDetected.value === 'positive') {
        const afbGrade = document.querySelector('input[name="afb_grade"]:checked');
        if (!afbGrade) {
            e.preventDefault();
            alert('Please select AFB grade for positive detection.');
            return false;
        }
    }
    
    return true;
});

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl+S to save draft
    if (e.ctrlKey && e.key === 's') {
        e.preventDefault();
        document.querySelector('button[value="save_draft"]').click();
    }
    // Ctrl+Enter to submit for review
    if (e.ctrlKey && e.key === 'Enter') {
        e.preventDefault();
        document.querySelector('button[value="submit_review"]').click();
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>