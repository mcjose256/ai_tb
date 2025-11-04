<?php
/**
 * Upload Images - TB AI Validation Platform
 * Upload digitized ZN-stained sputum slide images
 */

$pageTitle = "Upload Images";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();

// Check permission
if (!hasPermission('images', 'create')) {
    $_SESSION['error_message'] = 'You do not have permission to upload images.';
    header('Location: list.php');
    exit();
}

// Get slides for dropdown
$slides_query = "SELECT s.slide_id, s.slide_code, p.first_name, p.surname, p.patient_number
                 FROM slides s
                 LEFT JOIN patients p ON s.patient_id = p.patient_id
                 WHERE s.status != 'excluded'
                 ORDER BY s.created_at DESC";
$slides = $conn->query($slides_query);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slide_id = intval($_POST['slide_id'] ?? 0);
    $magnification = sanitize($_POST['magnification'] ?? '');
    $field_number = intval($_POST['field_number'] ?? 0);
    $notes = sanitize($_POST['notes'] ?? '');
    
    // Validate
    $errors = [];
    
    if ($slide_id <= 0) {
        $errors[] = 'Please select a slide.';
    }
    
    if (empty($magnification)) {
        $errors[] = 'Please specify magnification.';
    }
    
    if (!isset($_FILES['images']) || empty($_FILES['images']['name'][0])) {
        $errors[] = 'Please select at least one image to upload.';
    }
    
    if (empty($errors)) {
        $upload_dir = '../../uploads/slides/originals/';
        $thumbnail_dir = '../../uploads/slides/thumbnails/';
        
        // Create directories if they don't exist
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        if (!file_exists($thumbnail_dir)) {
            mkdir($thumbnail_dir, 0755, true);
        }
        
        $uploaded_count = 0;
        $failed_count = 0;
        
        $total_files = count($_FILES['images']['name']);
        
        for ($i = 0; $i < $total_files; $i++) {
            if ($_FILES['images']['error'][$i] === UPLOAD_ERR_OK) {
                $tmp_name = $_FILES['images']['tmp_name'][$i];
                $original_name = $_FILES['images']['name'][$i];
                $file_size = $_FILES['images']['size'][$i];
                
                // Validate file type
                $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/tiff'];
                $file_type = mime_content_type($tmp_name);
                
                if (!in_array($file_type, $allowed_types)) {
                    $failed_count++;
                    continue;
                }
                
                // Validate file size (max 50MB)
                if ($file_size > 50 * 1024 * 1024) {
                    $failed_count++;
                    continue;
                }
                
                // Generate unique filename
                $extension = pathinfo($original_name, PATHINFO_EXTENSION);
                $filename = 'IMG_' . time() . '_' . uniqid() . '.' . $extension;
                $filepath = $upload_dir . $filename;
                
                // Move uploaded file
                if (move_uploaded_file($tmp_name, $filepath)) {
                    // Get image dimensions
                    $image_info = getimagesize($filepath);
                    $width = $image_info[0] ?? 0;
                    $height = $image_info[1] ?? 0;
                    
                    // Generate thumbnail
                    $thumbnail_filename = 'thumb_' . $filename;
                    $thumbnail_path = $thumbnail_dir . $thumbnail_filename;
                    generateThumbnail($filepath, $thumbnail_path, 300, 300);
                    
                    // Insert into database
                    $stmt = $conn->prepare("INSERT INTO images 
                        (slide_id, filename, filepath, thumbnail_path, file_size_bytes, 
                         image_format, width_px, height_px, magnification, field_number, 
                         status, uploaded_by, notes, uploaded_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'uploaded', ?, ?, NOW())");
                    
                    $relative_path = 'uploads/slides/originals/' . $filename;
                    $relative_thumb = 'uploads/slides/thumbnails/' . $thumbnail_filename;
                    $current_user_id = $_SESSION['user_id'];
                    
                    $stmt->bind_param("isssisiiisis", 
                        $slide_id, $filename, $relative_path, $relative_thumb, 
                        $file_size, $extension, $width, $height, $magnification, 
                        $field_number, $current_user_id, $notes
                    );
                    
                    if ($stmt->execute()) {
                        $uploaded_count++;
                    } else {
                        $failed_count++;
                        unlink($filepath); // Delete file if DB insert fails
                        if (file_exists($thumbnail_path)) {
                            unlink($thumbnail_path);
                        }
                    }
                    $stmt->close();
                } else {
                    $failed_count++;
                }
            } else {
                $failed_count++;
            }
        }
        
        // Set success/error messages
        if ($uploaded_count > 0) {
            $_SESSION['success_message'] = "$uploaded_count image(s) uploaded successfully!";
            if ($failed_count > 0) {
                $_SESSION['success_message'] .= " ($failed_count failed)";
            }
            header('Location: list.php?slide_id=' . $slide_id);
            exit();
        } else {
            $_SESSION['error_message'] = "Failed to upload images. Please try again.";
        }
    } else {
        $_SESSION['error_message'] = implode('<br>', $errors);
    }
}

require_once '../../includes/header.php';
?>

<div class="container mt-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="../dashboard/index.php">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="list.php">Images</a></li>
            <li class="breadcrumb-item active">Upload</li>
        </ol>
    </nav>

    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h2><i class="fas fa-upload"></i> Upload Images</h2>
            <p class="text-muted">Upload digitized ZN-stained sputum slide images</p>
        </div>
        <div class="col-md-4 text-end">
            <a href="list.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left"></i> Back to Gallery
            </a>
        </div>
    </div>

    <!-- Upload Form -->
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-image"></i> Image Upload Form</h5>
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" id="uploadForm">
                        
                        <!-- Slide Selection -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-microscope"></i> Select Slide <span class="text-danger">*</span>
                            </label>
                            <select name="slide_id" class="form-select" required>
                                <option value="">-- Select Slide --</option>
                                <?php while ($slide = $slides->fetch_assoc()): ?>
                                    <option value="<?= $slide['slide_id'] ?>">
                                        <?= htmlspecialchars($slide['slide_code']) ?> - 
                                        <?= htmlspecialchars($slide['first_name'] . ' ' . $slide['surname']) ?> 
                                        (<?= htmlspecialchars($slide['patient_number']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="form-text text-muted">Select the slide these images belong to</small>
                        </div>

                        <!-- Magnification -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-search-plus"></i> Magnification <span class="text-danger">*</span>
                            </label>
                            <select name="magnification" class="form-select" required>
                                <option value="">-- Select Magnification --</option>
                                <option value="10x">10x</option>
                                <option value="20x">20x</option>
                                <option value="40x">40x</option>
                                <option value="100x oil">100x (oil immersion)</option>
                            </select>
                        </div>

                        <!-- Field Number -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-hashtag"></i> Field Number (Optional)
                            </label>
                            <input type="number" name="field_number" class="form-control" 
                                   placeholder="e.g., 1, 2, 3..." min="0">
                            <small class="form-text text-muted">Field number if multiple fields are being captured</small>
                        </div>

                        <!-- Image Upload -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-images"></i> Select Images <span class="text-danger">*</span>
                            </label>
                            <input type="file" name="images[]" class="form-control" 
                                   accept="image/jpeg,image/jpg,image/png,image/tiff" 
                                   multiple required id="imageInput">
                            <small class="form-text text-muted">
                                Supported: JPG, PNG, TIFF | Max size: 50MB per image | You can select multiple images
                            </small>
                        </div>

                        <!-- Image Preview -->
                        <div id="imagePreview" class="mb-3" style="display: none;">
                            <label class="form-label">Preview:</label>
                            <div id="previewContainer" class="d-flex flex-wrap gap-2"></div>
                        </div>

                        <!-- Notes -->
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-sticky-note"></i> Notes (Optional)
                            </label>
                            <textarea name="notes" class="form-control" rows="3" 
                                      placeholder="Any additional notes about these images..."></textarea>
                        </div>

                        <!-- Submit Buttons -->
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="list.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-upload"></i> Upload Images
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Upload Guidelines -->
            <div class="card mt-3">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-info-circle"></i> Upload Guidelines</h6>
                </div>
                <div class="card-body">
                    <ul class="mb-0">
                        <li>Use high-resolution images (minimum 1024x1024 pixels)</li>
                        <li>Ensure proper focus and even illumination</li>
                        <li>Capture at least 100 fields per slide (as per study protocol)</li>
                        <li>Use standard ZN staining procedure</li>
                        <li>Save in lossless format (TIFF or PNG preferred)</li>
                        <li>Name files systematically for easy tracking</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Image preview
document.getElementById('imageInput').addEventListener('change', function(e) {
    const previewContainer = document.getElementById('previewContainer');
    const previewSection = document.getElementById('imagePreview');
    previewContainer.innerHTML = '';
    
    if (this.files.length > 0) {
        previewSection.style.display = 'block';
        
        Array.from(this.files).forEach((file, index) => {
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const div = document.createElement('div');
                    div.className = 'position-relative';
                    div.style.width = '100px';
                    div.style.height = '100px';
                    
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'img-thumbnail';
                    img.style.width = '100%';
                    img.style.height = '100%';
                    img.style.objectFit = 'cover';
                    
                    const badge = document.createElement('span');
                    badge.className = 'badge bg-primary position-absolute top-0 start-0 m-1';
                    badge.textContent = index + 1;
                    
                    div.appendChild(img);
                    div.appendChild(badge);
                    previewContainer.appendChild(div);
                }
                reader.readAsDataURL(file);
            }
        });
    } else {
        previewSection.style.display = 'none';
    }
});

// Form validation
document.getElementById('uploadForm').addEventListener('submit', function(e) {
    const fileInput = document.getElementById('imageInput');
    
    if (fileInput.files.length === 0) {
        e.preventDefault();
        alert('Please select at least one image to upload.');
        return false;
    }
    
    // Check file sizes
    let oversized = false;
    Array.from(fileInput.files).forEach(file => {
        if (file.size > 50 * 1024 * 1024) {
            oversized = true;
        }
    });
    
    if (oversized) {
        e.preventDefault();
        alert('One or more files exceed the 50MB size limit. Please select smaller files.');
        return false;
    }
    
    // Show loading indicator
    const submitBtn = this.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
});
</script>

<?php require_once '../../includes/footer.php'; ?>