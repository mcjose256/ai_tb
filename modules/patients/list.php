<?php
/**
 * Patient List - TB AI Validation Study
 * Display all TB study patients with search and filter options
 * Study: Validation of AI-Driven Sputum Analysis Platform - MRRH
 */

$pageTitle = "TB Study - Patient List";

require_once '../../config/database.php';
require_once '../../config/session.php';
require_once '../../includes/functions.php';

// Require login
requireLogin();

// Get search and filter parameters
$search = get('search', '');
$hiv_filter = get('hiv_status', '');

// Build query
$query = "SELECT patient_id, patient_number, first_name, surname, age, sex, hiv_status, 
          contact_number, district, hospital, ip_number, op_number, created_at 
          FROM patients 
          WHERE is_active = 1";

// Add search filter if provided
if (!empty($search)) {
    $search = sanitize($search);
    $query .= " AND (first_name LIKE '%{$search}%' 
                 OR surname LIKE '%{$search}%' 
                 OR patient_number LIKE '%{$search}%'
                 OR contact_number LIKE '%{$search}%'
                 OR ip_number LIKE '%{$search}%'
                 OR op_number LIKE '%{$search}%'
                 OR district LIKE '%{$search}%')";
}

// Add HIV status filter if provided
if (!empty($hiv_filter)) {
    $hiv_filter = sanitize($hiv_filter);
    $query .= " AND hiv_status = '{$hiv_filter}'";
}

$query .= " ORDER BY patient_id DESC";

$result = $conn->query($query);

// Get counts for HIV status
$hiv_counts = [
    'positive' => 0,
    'negative' => 0,
    'unknown' => 0
];

$count_query = "SELECT hiv_status, COUNT(*) as count FROM patients WHERE is_active = 1 GROUP BY hiv_status";
$count_result = $conn->query($count_query);
while ($row = $count_result->fetch_assoc()) {
    $hiv_counts[$row['hiv_status']] = $row['count'];
}

require_once '../../includes/header.php';
?>

<div class="container">
    <div class="content-wrapper">
        <!-- Page Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <div>
                <h1>TB Study - Patient Registry</h1>
                <p style="color: #718096; margin-top: 0.5rem;">
                    Managing patients from TB investigations (2024-2025) at MRRH
                </p>
            </div>
            <a href="add.php" class="btn btn-primary">+ Add New TB Patient</a>
        </div>

        <!-- HIV Status Summary Cards -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
            <div class="card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem;">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">Total Patients</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo array_sum($hiv_counts); ?>
                </div>
            </div>
            
            <div class="card" style="background: linear-gradient(135deg, #DC2626 0%, #991B1B 100%); color: white; padding: 1.5rem; cursor: pointer;" 
                 onclick="window.location.href='?hiv_status=positive'">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">HIV Positive</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $hiv_counts['positive']; ?>
                </div>
                <div style="font-size: 0.75rem; opacity: 0.8; margin-top: 0.25rem;">High TB risk</div>
            </div>
            
            <div class="card" style="background: linear-gradient(135deg, #10B981 0%, #059669 100%); color: white; padding: 1.5rem; cursor: pointer;"
                 onclick="window.location.href='?hiv_status=negative'">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">HIV Negative</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $hiv_counts['negative']; ?>
                </div>
            </div>
            
            <div class="card" style="background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%); color: white; padding: 1.5rem; cursor: pointer;"
                 onclick="window.location.href='?hiv_status=unknown'">
                <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.5rem;">HIV Unknown</div>
                <div style="font-size: 2rem; font-weight: 700;">
                    <?php echo $hiv_counts['unknown']; ?>
                </div>
            </div>
        </div>
        
        <!-- Show success/error messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <?php echo showSuccess($_SESSION['success_message']); ?>
            <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <?php echo showError($_SESSION['error_message']); ?>
            <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Search and Filters -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <form method="GET" action="" class="search-form">
                <div style="display: grid; grid-template-columns: 1fr auto auto auto; gap: 0.75rem; align-items: end;">
                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">Search Patients</label>
                        <input 
                            type="text" 
                            name="search" 
                            class="form-control" 
                            placeholder="Search by name, TB patient number, phone, IP/OP, district..."
                            value="<?php echo htmlspecialchars($search); ?>"
                        >
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-weight: 500; font-size: 0.9rem;">HIV Status</label>
                        <select name="hiv_status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="positive" <?php echo $hiv_filter === 'positive' ? 'selected' : ''; ?>>HIV Positive</option>
                            <option value="negative" <?php echo $hiv_filter === 'negative' ? 'selected' : ''; ?>>HIV Negative</option>
                            <option value="unknown" <?php echo $hiv_filter === 'unknown' ? 'selected' : ''; ?>>Unknown</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Filter</button>
                    
                    <?php if (!empty($search) || !empty($hiv_filter)): ?>
                        <a href="list.php" class="btn btn-secondary">Clear Filters</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Patients Table -->
        <div class="table-responsive">
            <table data-sortable>
                <thead>
                    <tr>
                        <th data-sort>ID</th>
                        <th data-sort>TB Patient Number</th>
                        <th data-sort>Patient Name</th>
                        <th data-sort>Age</th>
                        <th data-sort>Sex</th>
                        <th data-sort>HIV Status</th>
                        <th data-sort>District</th>
                        <th data-sort>Hospital</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $row['patient_id']; ?></td>
                                <td>
                                    <?php if (!empty($row['patient_number'])): ?>
                                        <span class="badge badge-primary" style="font-size: 0.85rem; font-weight: 600; font-family: monospace;">
                                            <?php echo htmlspecialchars($row['patient_number']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Not Generated</span>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($row['ip_number'])): ?>
                                        <br><span class="badge badge-info" style="font-size: 0.7rem; margin-top: 0.25rem;">IP: <?php echo htmlspecialchars($row['ip_number']); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['op_number'])): ?>
                                        <br><span class="badge badge-info" style="font-size: 0.7rem; margin-top: 0.25rem;">OP: <?php echo htmlspecialchars($row['op_number']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['surname']); ?></strong>
                                </td>
                                <td>
                                    <?php echo $row['age']; ?> years
                                    <?php if ($row['age'] >= 15): ?>
                                        <span style="color: #10B981; font-size: 0.75rem;">✓</span>
                                    <?php else: ?>
                                        <span style="color: #DC2626; font-size: 0.75rem;" title="Below study age">⚠️</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo ucfirst($row['sex']); ?></td>
                                <td>
                                    <?php
                                    $hiv_status = $row['hiv_status'];
                                    $badge_class = '';
                                    $badge_icon = '';
                                    
                                    switch($hiv_status) {
                                        case 'positive':
                                            $badge_class = 'badge-danger';
                                            $badge_icon = '🔴';
                                            break;
                                        case 'negative':
                                            $badge_class = 'badge-success';
                                            $badge_icon = '✓';
                                            break;
                                        case 'unknown':
                                            $badge_class = 'badge-warning';
                                            $badge_icon = '?';
                                            break;
                                    }
                                    ?>
                                    <span class="badge <?php echo $badge_class; ?>" style="font-size: 0.85rem;">
                                        <?php echo $badge_icon; ?> <?php echo ucfirst($hiv_status); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($row['district']); ?></td>
                                <td><?php echo htmlspecialchars($row['hospital']); ?></td>
                                <td>
                                    <div style="display: flex; gap: 0.5rem;">
                                        <a href="view.php?id=<?php echo $row['patient_id']; ?>" 
                                           class="btn btn-sm btn-primary" 
                                           title="View Details">
                                            View
                                        </a>
                                        <a href="edit.php?id=<?php echo $row['patient_id']; ?>" 
                                           class="btn btn-sm btn-secondary" 
                                           title="Edit Patient">
                                            Edit
                                        </a>
                                        <?php if (hasPermission('delete', 'patients')): ?>
                                            <a href="delete.php?id=<?php echo $row['patient_id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to delete this TB patient?')"
                                               title="Delete Patient">
                                                Delete
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 3rem; color: #718096;">
                                <div>
                                    <strong>No TB patients found</strong>
                                    <p style="margin-top: 0.5rem;">
                                        <?php if (!empty($search) || !empty($hiv_filter)): ?>
                                            No results match your search criteria
                                        <?php else: ?>
                                            Start by registering your first TB study patient
                                        <?php endif; ?>
                                    </p>
                                    <?php if (empty($search) && empty($hiv_filter)): ?>
                                        <a href="add.php" class="btn btn-primary" style="margin-top: 1rem;">Add First TB Patient</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Summary -->
        <?php if ($result && $result->num_rows > 0): ?>
            <div style="margin-top: 1.5rem; padding: 1rem; background: white; border-radius: 8px; text-align: center; color: #718096;">
                Showing <strong><?php echo $result->num_rows; ?></strong> patient(s)
                <?php if (!empty($search)): ?>
                    matching "<?php echo htmlspecialchars($search); ?>"
                <?php endif; ?>
                <?php if (!empty($hiv_filter)): ?>
                    with HIV status: <strong><?php echo ucfirst($hiv_filter); ?></strong>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>