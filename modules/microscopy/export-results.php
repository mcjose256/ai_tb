<?php
/**
 * Export Microscopy Resulted Dataset
 * Export Microscopy Resulted images metadata for ML training
 */

$pageTitle = "Export Microscopy Resulted Dataset";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

requireLogin();
requirePermission('Microscopy Resulting', 'export');

// Handle export request
if (isset($_GET['format'])) {
    $format = sanitize($_GET['format']);
    
    // Get all Microscopy Resulted images with metadata
    $query = "SELECT 
                i.image_id,
                i.file_name,
                i.original_file_name,
                i.storage_url,
                i.ground_truth_Microscopy Result,
                i.Microscopy Resulting_confidence,
                i.Microscopy Resulting_notes,
                i.Microscopy Resulted_at,
                i.magnification,
                i.staining,
                i.quality_score,
                i.width,
                i.height,
                s.specimen_number,
                p.patient_id,
                p.age,
                p.district,
                u.full_name as Microscopy Resulted_by_name
              FROM images i
              LEFT JOIN specimens s ON i.specimen_id = s.specimen_id
              LEFT JOIN patients p ON i.patient_id = p.patient_id
              LEFT JOIN users u ON i.Microscopy Resulted_by = u.user_id
              WHERE i.is_Microscopy Resulted = 1
              ORDER BY i.ground_truth_Microscopy Result, i.image_id";
    
    $result = $conn->query($query);
    
    if ($format === 'complete') {
        // COMPLETE DATASET EXPORT - Images + Metadata as ZIP
        
        // Create temporary directory for export
        $timestamp = date('Y-m-d_His');
        $export_dir = __DIR__ . '/../../exports/dataset_' . $timestamp;
        $images_dir = $export_dir . '/images';
        
        if (!file_exists($export_dir)) {
            mkdir($export_dir, 0755, true);
            mkdir($images_dir, 0755, true);
        }
        
        // Create metadata CSV
        $metadata_file = $export_dir . '/metadata.csv';
        $csv_file = fopen($metadata_file, 'w');
        
        // CSV Headers
        fputcsv($csv_file, [
            'filename',
            'Microscopy Result',
            'confidence',
            'magnification',
            'staining',
            'quality_score',
            'width',
            'height',
            'specimen_number',
            'patient_age',
            'district',
            'Microscopy Resulted_by',
            'Microscopy Resulted_date',
            'notes'
        ]);
        
        $image_counter = 1;
        $copied_count = 0;
        
        while ($row = $result->fetch_assoc()) {
            // Generate organized filename
            $extension = pathinfo($row['file_name'], PATHINFO_EXTENSION);
            $new_filename = $row['ground_truth_Microscopy Result'] . '_' . sprintf('%04d', $image_counter) . '.' . $extension;
            
            // Source file path
            $source = __DIR__ . '/../../' . $row['storage_url'];
            $destination = $images_dir . '/' . $new_filename;
            
            // Copy image file
            if (file_exists($source)) {
                copy($source, $destination);
                $copied_count++;
                
                // Write metadata to CSV
                fputcsv($csv_file, [
                    $new_filename,
                    $row['ground_truth_Microscopy Result'],
                    $row['Microscopy Resulting_confidence'],
                    $row['magnification'],
                    $row['staining'],
                    $row['quality_score'],
                    $row['width'],
                    $row['height'],
                    $row['specimen_number'],
                    $row['age'],
                    $row['district'],
                    $row['Microscopy Resulted_by_name'],
                    $row['Microscopy Resulted_at'],
                    $row['Microscopy Resulting_notes']
                ]);
            }
            
            $image_counter++;
        }
        fclose($csv_file);
        
        // Create README file
        $readme = "CERVICAL CANCER Microscopy ResultED DATASET\n";
        $readme .= "================================\n\n";
        $readme .= "Export Date: " . date('Y-m-d H:i:s') . "\n";
        $readme .= "Total Images: " . $copied_count . "\n";
        $readme .= "Platform: CervixDx AI Platform v1.0\n\n";
        $readme .= "Microscopy Result CATEGORIES:\n";
        $readme .= "-----------------\n";
        $readme .= "normal            - Normal cervical tissue\n";
        $readme .= "cin1              - Cervical Intraepithelial Neoplasia Grade 1\n";
        $readme .= "cin2              - Cervical Intraepithelial Neoplasia Grade 2\n";
        $readme .= "cin3              - Cervical Intraepithelial Neoplasia Grade 3\n";
        $readme .= "invasive_carcinoma - Invasive cervical carcinoma\n";
        $readme .= "inadequate        - Inadequate sample quality\n\n";
        $readme .= "FILE STRUCTURE:\n";
        $readme .= "---------------\n";
        $readme .= "images/           - Directory containing all Microscopy Resulted image files\n";
        $readme .= "metadata.csv      - Complete metadata for all images\n";
        $readme .= "README.txt        - This file\n\n";
        $readme .= "FILENAME FORMAT:\n";
        $readme .= "----------------\n";
        $readme .= "Images are named: [Microscopy Result]_[number].[extension]\n";
        $readme .= "Example: cin2_0042.jpg\n\n";
        $readme .= "USAGE FOR ML TRAINING:\n";
        $readme .= "----------------------\n";
        $readme .= "1. Extract this ZIP file\n";
        $readme .= "2. Load images from the images/ directory\n";
        $readme .= "3. Use metadata.csv for microscopy_results and additional features\n";
        $readme .= "4. Split data into train/validation/test sets\n";
        $readme .= "5. Apply appropriate data augmentation\n\n";
        $readme .= "For questions, contact the pathology team.\n";
        
        file_put_contents($export_dir . '/README.txt', $readme);
        
        // Create ZIP archive
        $zip_filename = 'cervical_cancer_dataset_' . $timestamp . '.zip';
        $zip_path = __DIR__ . '/../../exports/' . $zip_filename;
        
        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            // Add all files to ZIP recursively
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($export_dir),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            
            foreach ($files as $file) {
                if (!$file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($export_dir) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
            $zip->close();
            
            // Clean up temporary directory
            function deleteDirectory($dir) {
                if (!file_exists($dir)) return true;
                if (!is_dir($dir)) return unlink($dir);
                foreach (scandir($dir) as $item) {
                    if ($item == '.' || $item == '..') continue;
                    if (!deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) return false;
                }
                return rmdir($dir);
            }
            deleteDirectory($export_dir);
            
            // Download ZIP file
            if (file_exists($zip_path)) {
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $zip_filename . '"');
                header('Content-Length: ' . filesize($zip_path));
                readfile($zip_path);
                
                // Delete ZIP after download
                unlink($zip_path);
                exit;
            }
        } else {
            $_SESSION['error_message'] = 'Failed to create ZIP archive.';
        }
        
    } elseif ($format === 'csv') {
        // CSV Export (metadata only)
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="Microscopy Resulted_metadata_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        fputcsv($output, [
            'Image ID', 'File Name', 'Storage URL', 'Ground Truth Microscopy Result',
            'Confidence', 'Magnification', 'Staining', 'Quality Score',
            'Width', 'Height', 'Specimen Number', 'Patient Age', 'District',
            'Microscopy Resulted By', 'Microscopy Resulted Date', 'Notes'
        ]);
        
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['image_id'], $row['file_name'], $row['storage_url'],
                $row['ground_truth_Microscopy Result'], $row['Microscopy Resulting_confidence'],
                $row['magnification'], $row['staining'], $row['quality_score'],
                $row['width'], $row['height'], $row['specimen_number'],
                $row['age'], $row['district'], $row['Microscopy Resulted_by_name'],
                $row['Microscopy Resulted_at'], $row['Microscopy Resulting_notes']
            ]);
        }
        
        fclose($output);
        exit;
        
    } elseif ($format === 'json') {
        // JSON Export (metadata only)
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="Microscopy Resulted_metadata_' . date('Y-m-d') . '.json"');
        
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'image_id' => $row['image_id'],
                'file_name' => $row['file_name'],
                'storage_url' => $row['storage_url'],
                'ground_truth_Microscopy Result' => $row['ground_truth_Microscopy Result'],
                'confidence' => $row['Microscopy Resulting_confidence'],
                'metadata' => [
                    'magnification' => $row['magnification'],
                    'staining' => $row['staining'],
                    'quality_score' => $row['quality_score'],
                    'dimensions' => ['width' => $row['width'], 'height' => $row['height']]
                ],
                'specimen' => [
                    'specimen_number' => $row['specimen_number'],
                    'patient_age' => $row['age'],
                    'district' => $row['district']
                ],
                'Microscopy Resulting' => [
                    'Microscopy Resulted_by' => $row['Microscopy Resulted_by_name'],
                    'Microscopy Resulted_at' => $row['Microscopy Resulted_at'],
                    'notes' => $row['Microscopy Resulting_notes']
                ]
            ];
        }
        
        echo json_encode([
            'export_date' => date('Y-m-d H:i:s'),
            'total_images' => count($data),
            'data' => $data
        ], JSON_PRETTY_PRINT);
        exit;
    }
}

// Get dataset statistics
$stats_query = "SELECT 
    COUNT(*) as total_Microscopy Resulted,
    COUNT(DISTINCT patient_id) as unique_patients,
    COUNT(DISTINCT specimen_id) as unique_specimens,
    AVG(quality_score) as avg_quality
    FROM images 
    WHERE is_Microscopy Resulted = 1";
$stats = $conn->query($stats_query)->fetch_assoc();

// Get Microscopy Result distribution
$Microscopy Result_dist_query = "SELECT ground_truth_Microscopy Result, COUNT(*) as count 
                     FROM images 
                     WHERE is_Microscopy Resulted = 1 
                     GROUP BY ground_truth_Microscopy Result";
$Microscopy Result_dist_result = $conn->query($Microscopy Result_dist_query);
$Microscopy Result_distribution = [];
while ($row = $Microscopy Result_dist_result->fetch_assoc()) {
    $Microscopy Result_distribution[$row['ground_truth_Microscopy Result']] = $row['count'];
}

require_once '../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="fas fa-download"></i> Export Microscopy Resulted Dataset</h1>
    <p>Download Microscopy Resulted images metadata for ML model training</p>
</div>

<!-- Dataset Statistics -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
            <i class="fas fa-images"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo number_format($stats['total_Microscopy Resulted']); ?></div>
            <div class="stat-Microscopy Result">Total Microscopy Resulted Images</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #4299e1, #3182ce);">
            <i class="fas fa-user-injured"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo number_format($stats['unique_patients']); ?></div>
            <div class="stat-Microscopy Result">Unique Patients</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #48bb78, #38a169);">
            <i class="fas fa-vial"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo number_format($stats['unique_specimens']); ?></div>
            <div class="stat-Microscopy Result">Unique Specimens</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: linear-gradient(135deg, #ed8936, #dd6b20);">
            <i class="fas fa-star"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?php echo number_format($stats['avg_quality'], 1); ?>/10</div>
            <div class="stat-Microscopy Result">Avg Quality Score</div>
        </div>
    </div>
</div>

<!-- Microscopy Result Distribution -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Microscopy Result Distribution</h3>
    </div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <?php
            $Microscopy Result_info = [
                'normal' => ['name' => 'Normal', 'color' => '#48bb78', 'icon' => 'fa-check-circle'],
                'cin1' => ['name' => 'CIN I', 'color' => '#4299e1', 'icon' => 'fa-circle'],
                'cin2' => ['name' => 'CIN II', 'color' => '#ed8936', 'icon' => 'fa-circle'],
                'cin3' => ['name' => 'CIN III', 'color' => '#f56565', 'icon' => 'fa-circle'],
                'invasive_carcinoma' => ['name' => 'Invasive Carcinoma', 'color' => '#9f7aea', 'icon' => 'fa-exclamation-triangle'],
                'inadequate' => ['name' => 'Inadequate', 'color' => '#718096', 'icon' => 'fa-ban']
            ];
            
            foreach ($Microscopy Result_info as $key => $info):
                $count = isset($Microscopy Result_distribution[$key]) ? $Microscopy Result_distribution[$key] : 0;
                $percentage = $stats['total_Microscopy Resulted'] > 0 ? ($count / $stats['total_Microscopy Resulted'] * 100) : 0;
            ?>
            <div style="padding: 1rem; background: #f7fafc; border-radius: 8px; border-left: 4px solid <?php echo $info['color']; ?>;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="font-size: 1.5rem; font-weight: 700; color: #1a202c;"><?php echo $count; ?></div>
                        <div style="font-size: 0.875rem; color: #718096; margin-top: 0.25rem;"><?php echo $info['name']; ?></div>
                    </div>
                    <div style="font-size: 1.25rem; color: <?php echo $info['color']; ?>;">
                        <i class="fas <?php echo $info['icon']; ?>"></i>
                    </div>
                </div>
                <div style="margin-top: 0.5rem; font-size: 0.875rem; color: #4a5568;">
                    <?php echo number_format($percentage, 1); ?>% of total
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Export Options -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Export Options</h3>
    </div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
            
            <!-- Complete Dataset Export (RECOMMENDED) -->
            <div style="padding: 2rem; border: 3px solid #48bb78; border-radius: 12px; text-align: center; background: linear-gradient(135deg, #f0fff4 0%, #e6fffa 100%);">
                <div style="font-size: 3.5rem; color: #48bb78; margin-bottom: 1rem;">
                    <i class="fas fa-file-archive"></i>
                </div>
                <h4 style="margin-bottom: 0.5rem; color: #22543d;">Complete Dataset</h4>
                <p style="color: #2d3748; font-size: 0.875rem; margin-bottom: 1.5rem;">
                    <strong>ZIP archive with actual images + metadata CSV.</strong><br>
                    Ready for immediate ML model training.
                </p>
                <a href="?format=complete" class="btn btn-success btn-lg" style="width: 100%; font-size: 1.1rem;">
                    <i class="fas fa-download"></i> Download Complete Dataset
                </a>
                <p style="margin-top: 1rem; font-size: 0.75rem; color: #718096;">
                    Estimated size: ~<?php echo number_format($stats['total_Microscopy Resulted'] * 2.5); ?> MB
                </p>
            </div>
            
            <!-- CSV Export -->
            <div style="padding: 2rem; border: 2px solid #e2e8f0; border-radius: 12px; text-align: center;">
                <div style="font-size: 3rem; color: #48bb78; margin-bottom: 1rem;">
                    <i class="fas fa-file-csv"></i>
                </div>
                <h4 style="margin-bottom: 0.5rem;">CSV Format</h4>
                <p style="color: #718096; font-size: 0.875rem; margin-bottom: 1.5rem;">
                    Metadata only for spreadsheet applications and analysis.
                </p>
                <a href="?format=csv" class="btn btn-success" style="width: 100%;">
                    <i class="fas fa-download"></i> Download CSV
                </a>
            </div>
            
            <!-- JSON Export -->
            <div style="padding: 2rem; border: 2px solid #e2e8f0; border-radius: 12px; text-align: center;">
                <div style="font-size: 3rem; color: #4299e1; margin-bottom: 1rem;">
                    <i class="fas fa-file-code"></i>
                </div>
                <h4 style="margin-bottom: 0.5rem;">JSON Format</h4>
                <p style="color: #718096; font-size: 0.875rem; margin-bottom: 1.5rem;">
                    Metadata only for APIs and programmatic access.
                </p>
                <a href="?format=json" class="btn btn-primary" style="width: 100%;">
                    <i class="fas fa-download"></i> Download JSON
                </a>
            </div>
        </div>
        
        <div style="margin-top: 2rem; padding: 1rem; background: #bee3f8; border-radius: 8px; border-left: 4px solid #4299e1;">
            <p style="margin: 0; color: #2c5282; font-size: 0.875rem;">
                <i class="fas fa-info-circle"></i> <strong>Note:</strong> 
                The Complete Dataset includes actual image files. CSV and JSON exports contain metadata with file paths only.
            </p>
        </div>
    </div>
</div>

<!-- Dataset Information -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Dataset Information</h3>
    </div>
    <div class="card-body">
        <div style="display: grid; gap: 0.75rem;">
            <div style="display: flex; justify-content: space-between; padding: 0.75rem; background: #f7fafc; border-radius: 6px;">
                <span style="font-weight: 600; color: #4a5568;">Total Images:</span>
                <span><?php echo number_format($stats['total_Microscopy Resulted']); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; padding: 0.75rem; background: #f7fafc; border-radius: 6px;">
                <span style="font-weight: 600; color: #4a5568;">Export Date:</span>
                <span><?php echo date('F d, Y'); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; padding: 0.75rem; background: #f7fafc; border-radius: 6px;">
                <span style="font-weight: 600; color: #4a5568;">Platform Version:</span>
                <span>v1.0</span>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>
