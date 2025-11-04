<?php
/**
 * View Patient Details - TB AI Validation Study
 * Display complete TB patient information with slides and AI analysis
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "TB Patient Details";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require login
requireLogin();

// Get patient ID from URL
$patient_id = intval(get('id'));

if (empty($patient_id)) {
    redirect('list.php');
}

// Fetch patient details
$stmt = $conn->prepare("SELECT * FROM patients WHERE patient_id = ? AND is_active = 1");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    redirect('list.php');
}

$patient = $result->fetch_assoc();
$stmt->close();

// Get related slides count
$slide_count = $conn->query("SELECT COUNT(*) as count FROM slides WHERE patient_id = {$patient_id}")->fetch_assoc()['count'];

// Get related images count (through slides relationship)
// Images belong to slides, slides belong to patients
$image_count_query = "SELECT COUNT(DISTINCT i.image_id) as count 
                      FROM images i 
                      INNER JOIN slides s ON i.slide_id = s.slide_id 
                      WHERE s.patient_id = {$patient_id}";
$image_count_result = $conn->query($image_count_query);
$image_count = $image_count_result ? $image_count_result->fetch_assoc()['count'] : 0;

// Get recent slides with smear grades
$slides = $conn->query("SELECT slide_id, slide_code, sample_type, collection_date, 
                        sample_quality, smear_grade, bacilli_count, status
                        FROM slides 
                        WHERE patient_id = {$patient_id} 
                        ORDER BY collection_date DESC 
                        LIMIT 5");

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="content-wrapper">
        <!-- Page Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <div>
                <h1><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['surname']); ?></h1>
                <p style="color: #718096; margin-top: 0.5rem;">
                    <strong style="font-family: monospace; color: #667eea;"><?php echo htmlspecialchars($patient['patient_number']); ?></strong>
                    <?php if (!empty($patient['ip_number'])): ?>
                        | IP: <?php echo htmlspecialchars($patient['ip_number']); ?>
                    <?php endif; ?>
                    <?php if (!empty($patient['op_number'])): ?>
                        | OP: <?php echo htmlspecialchars($patient['op_number']); ?>
                    <?php endif; ?>
                </p>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <a href="edit.php?id=<?php echo $patient_id; ?>" class="btn btn-primary">Edit Patient</a>
                <a href="list.php" class="btn btn-outline">Back to List</a>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-section" style="margin-bottom: 2rem;">
            <div class="stat-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h3><?php echo $patient['age']; ?> years</h3>
                <p>Age <?php echo $patient['age'] >= 15 ? '✓ Eligible' : '⚠️ Below 15'; ?></p>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #10B981 0%, #059669 100%); color: white;">
                <h3><?php echo $slide_count; ?></h3>
                <p>TB Slides</p>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%); color: white;">
                <h3><?php echo $image_count; ?></h3>
                <p>Digitized Images</p>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, <?php 
                echo $patient['hiv_status'] === 'positive' ? '#DC2626, #991B1B' : 
                    ($patient['hiv_status'] === 'negative' ? '#10B981, #059669' : '#F59E0B, #D97706'); 
            ?>); color: white;">
                <h3><?php echo ucfirst($patient['hiv_status']); ?></h3>
                <p>HIV Status</p>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;">
            <!-- Main Information -->
            <div>
                <!-- Personal Information -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e2e8f0;">
                        Personal Information
                    </h3>
                    <table style="width: 100%;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600; width: 35%;">First Name</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['first_name']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Surname</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['surname']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Date of Birth</td>
                            <td style="padding: 0.75rem;"><?php echo $patient['date_of_birth'] ? date('Y-m-d', strtotime($patient['date_of_birth'])) : 'N/A'; ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Age</td>
                            <td style="padding: 0.75rem;">
                                <?php echo $patient['age']; ?> years 
                                <?php if ($patient['age'] >= 15): ?>
                                    <span style="color: #10B981; font-weight: 600;">✓ Study Eligible (≥15 years)</span>
                                <?php else: ?>
                                    <span style="color: #DC2626; font-weight: 600;">⚠️ Below Study Age (<15 years)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Sex</td>
                            <td style="padding: 0.75rem;"><?php echo ucfirst($patient['sex']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0; <?php 
                            echo $patient['hiv_status'] === 'positive' ? 'background: #FEE2E2;' : ''; 
                        ?>">
                            <td style="padding: 0.75rem; font-weight: 600;">HIV Status</td>
                            <td style="padding: 0.75rem;">
                                <?php
                                $hiv_status = $patient['hiv_status'];
                                $badge_class = '';
                                $badge_icon = '';
                                $risk_text = '';
                                
                                switch($hiv_status) {
                                    case 'positive':
                                        $badge_class = 'badge-danger';
                                        $badge_icon = '🔴';
                                        $risk_text = '(High TB risk - HIV co-infection)';
                                        break;
                                    case 'negative':
                                        $badge_class = 'badge-success';
                                        $badge_icon = '✓';
                                        $risk_text = '';
                                        break;
                                    case 'unknown':
                                        $badge_class = 'badge-warning';
                                        $badge_icon = '?';
                                        $risk_text = '(Status pending)';
                                        break;
                                }
                                ?>
                                <span class="badge <?php echo $badge_class; ?>" style="font-size: 0.95rem; padding: 0.5rem 1rem;">
                                    <?php echo $badge_icon; ?> <?php echo ucfirst($hiv_status); ?>
                                </span>
                                <span style="color: #718096; font-size: 0.85rem; margin-left: 0.5rem;">
                                    <?php echo $risk_text; ?>
                                </span>
                            </td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Tribe</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['tribe']); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 0.75rem; font-weight: 600;">Race</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['race']); ?></td>
                        </tr>
                    </table>
                </div>

                <!-- Location Information -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e2e8f0;">
                        Location Information
                    </h3>
                    <table style="width: 100%;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600; width: 35%;">Village</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['village']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Sub-County</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['sub_county']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">County</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['county']); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 0.75rem; font-weight: 600;">District</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['district']); ?></td>
                        </tr>
                    </table>
                </div>

                <!-- Contact Information -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e2e8f0;">
                        Contact Information
                    </h3>
                    <table style="width: 100%;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600; width: 35%;">Contact Number</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['contact_number']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Next of Kin</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['next_of_kin_name']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Relationship</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['next_of_kin_relationship']); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 0.75rem; font-weight: 600;">Next of Kin Contact</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['next_of_kin_contact_number']); ?></td>
                        </tr>
                    </table>
                </div>

                <!-- Recent TB Slides -->
                <div class="card">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e2e8f0;">
                        <h3 style="margin: 0;">Recent TB Slides & Results</h3>
                        <a href="../slides/add.php?patient_id=<?php echo $patient_id; ?>" class="btn btn-sm btn-primary">+ Add TB Slide</a>
                    </div>
                    
                    <?php if ($slides && $slides->num_rows > 0): ?>
                        <table style="width: 100%;">
                            <thead style="background: #f7fafc;">
                                <tr>
                                    <th style="padding: 0.75rem; text-align: left;">Slide Code</th>
                                    <th style="padding: 0.75rem; text-align: left;">Sample Type</th>
                                    <th style="padding: 0.75rem; text-align: left;">Date</th>
                                    <th style="padding: 0.75rem; text-align: left;">Smear Grade</th>
                                    <th style="padding: 0.75rem; text-align: left;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($slide = $slides->fetch_assoc()): ?>
                                    <tr style="border-bottom: 1px solid #e2e8f0;">
                                        <td style="padding: 0.75rem;">
                                            <a href="../slides/view.php?id=<?php echo $slide['slide_id']; ?>" style="font-family: monospace; font-weight: 600;">
                                                <?php echo htmlspecialchars($slide['slide_code']); ?>
                                            </a>
                                        </td>
                                        <td style="padding: 0.75rem;"><?php echo ucfirst(str_replace('_', ' ', $slide['sample_type'])); ?></td>
                                        <td style="padding: 0.75rem;"><?php echo date('Y-m-d', strtotime($slide['collection_date'])); ?></td>
                                        <td style="padding: 0.75rem;">
                                            <?php if (!empty($slide['smear_grade'])): ?>
                                                <?php
                                                $grade_class = '';
                                                switch($slide['smear_grade']) {
                                                    case 'negative':
                                                        $grade_class = 'badge-success';
                                                        break;
                                                    case 'scanty':
                                                        $grade_class = 'badge-warning';
                                                        break;
                                                    default:
                                                        $grade_class = 'badge-danger';
                                                }
                                                ?>
                                                <span class="badge <?php echo $grade_class; ?>">
                                                    <?php echo ucfirst($slide['smear_grade']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="padding: 0.75rem;">
                                            <span class="badge badge-<?php echo $slide['status'] == 'analyzed' ? 'success' : 'info'; ?>">
                                                <?php echo ucfirst($slide['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="text-align: center; color: #718096; padding: 2rem;">
                            No TB slides recorded yet. Add the first slide to begin analysis.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sidebar -->
            <div>
                <!-- Hospital Information -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 2px solid #e2e8f0;">
                        Hospital Information
                    </h3>
                    <table style="width: 100%;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Hospital</td>
                            <td style="padding: 0.75rem; font-size: 0.9rem;"><?php echo htmlspecialchars($patient['hospital']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Unit</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['unit']); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">Ward</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['ward']); ?></td>
                        </tr>
                        <?php if (!empty($patient['ip_number'])): ?>
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.75rem; font-weight: 600;">IP Number</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['ip_number']); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!empty($patient['op_number'])): ?>
                        <tr>
                            <td style="padding: 0.75rem; font-weight: 600;">OP Number</td>
                            <td style="padding: 0.75rem;"><?php echo htmlspecialchars($patient['op_number']); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>

                <!-- TB Study Status -->
                <div class="card" style="background: linear-gradient(135deg, #FFF4E6 0%, #FEEBC8 100%); border-left: 4px solid #F59E0B;">
                    <h3 style="margin-bottom: 1rem; color: #92400E;">Study Eligibility</h3>
                    <div style="font-size: 0.9rem; color: #78350F;">
                        <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                            <?php if ($patient['age'] >= 15): ?>
                                <span style="color: #10B981; font-size: 1.2rem;">✓</span>
                                <span>Age requirement met (≥15 years)</span>
                            <?php else: ?>
                                <span style="color: #DC2626; font-size: 1.2rem;">✗</span>
                                <span>Below study age (<15 years)</span>
                            <?php endif; ?>
                        </div>
                        <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                            <span style="color: #10B981; font-size: 1.2rem;">✓</span>
                            <span>HIV status recorded</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <span style="color: <?php echo $slide_count > 0 ? '#10B981' : '#F59E0B'; ?>; font-size: 1.2rem;">
                                <?php echo $slide_count > 0 ? '✓' : '⚠️'; ?>
                            </span>
                            <span><?php echo $slide_count; ?> slide(s) collected</span>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem;">Quick Actions</h3>
                    <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                        <a href="../slides/add.php?patient_id=<?php echo $patient_id; ?>" class="btn btn-success" style="width: 100%; text-align: center;">
                            + Add TB Slide
                        </a>
                        <a href="edit.php?id=<?php echo $patient_id; ?>" class="btn btn-primary" style="width: 100%; text-align: center;">
                            Edit Patient
                        </a>
                        <?php if (hasPermission('delete', 'patients')): ?>
                            <a href="delete.php?id=<?php echo $patient_id; ?>" class="btn btn-danger" style="width: 100%; text-align: center;" 
                               onclick="return confirm('Are you sure you want to delete this TB patient and all related records?')">
                                Delete Patient
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- System Information -->
                <div class="card">
                    <h3 style="margin-bottom: 1.5rem;">System Information</h3>
                    <table style="width: 100%; font-size: 0.9rem;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 0.5rem; color: #718096;">Created</td>
                            <td style="padding: 0.5rem; text-align: right;"><?php echo date('Y-m-d H:i', strtotime($patient['created_at'])); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 0.5rem; color: #718096;">Last Updated</td>
                            <td style="padding: 0.5rem; text-align: right;"><?php echo date('Y-m-d H:i', strtotime($patient['updated_at'])); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>