<?php
// positions.php - Admin Positions Management Page
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in and is admin
if (!isLoggedIn() || !isAdmin()) {
    header('Location: login.php');
    exit();
}

$db = new Database();
$conn = $db->getConnection();

// Get current admin info
$user_id = $_SESSION['user_id'];
$user_query = "SELECT first_name, last_name, profile_image FROM users WHERE user_id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get selected election (default to most recent active election)
$election_id = isset($_GET['election_id']) ? (int)$_GET['election_id'] : 0;

// Get all elections for dropdown
$elections_query = "SELECT election_id, title, status FROM elections ORDER BY start_date DESC";
$elections_result = $conn->query($elections_query);
$elections = [];
if ($elections_result) {
    while ($row = $elections_result->fetch_assoc()) {
        $elections[] = $row;
    }
}

// If no election selected, use the most recent one
if ($election_id === 0 && !empty($elections)) {
    $election_id = $elections[0]['election_id'];
}

// Handle form submissions
$message = '';
$message_type = '';

// Add new position
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_position'])) {
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $max_candidates = (int)$_POST['max_candidates'];
    $display_order = (int)$_POST['display_order'];
    $status = sanitize($_POST['status']);
    
    $query = "INSERT INTO positions (election_id, title, description, max_candidates, display_order, status) 
              VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('issiis', $election_id, $title, $description, $max_candidates, $display_order, $status);
    
    if ($stmt->execute()) {
        $message = "Position added successfully!";
        $message_type = "success";
        logAction($conn, $user_id, 'add_position', "Added position: $title");
    } else {
        $message = "Error adding position: " . $conn->error;
        $message_type = "danger";
    }
}

// Edit position
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_position'])) {
    $position_id = (int)$_POST['position_id'];
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $max_candidates = (int)$_POST['max_candidates'];
    $display_order = (int)$_POST['display_order'];
    $status = sanitize($_POST['status']);
    
    $query = "UPDATE positions SET title = ?, description = ?, max_candidates = ?, display_order = ?, status = ? 
              WHERE position_id = ? AND election_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ssiisii', $title, $description, $max_candidates, $display_order, $status, $position_id, $election_id);
    
    if ($stmt->execute()) {
        $message = "Position updated successfully!";
        $message_type = "success";
        logAction($conn, $user_id, 'edit_position', "Edited position: $title");
    } else {
        $message = "Error updating position: " . $conn->error;
        $message_type = "danger";
    }
}

// Delete position
if (isset($_GET['delete'])) {
    $position_id = (int)$_GET['delete'];
    
    // Check if position has candidates
    $check_query = "SELECT COUNT(*) as count FROM candidates WHERE position_id = ?";
    $stmt = $conn->prepare($check_query);
    $stmt->bind_param('i', $position_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    if ($result['count'] > 0) {
        $message = "Cannot delete position with existing candidates. Close it instead.";
        $message_type = "warning";
    } else {
        $delete_query = "DELETE FROM positions WHERE position_id = ? AND election_id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param('ii', $position_id, $election_id);
        
        if ($stmt->execute()) {
            $message = "Position deleted successfully!";
            $message_type = "success";
            logAction($conn, $user_id, 'delete_position', "Deleted position ID: $position_id");
        } else {
            $message = "Error deleting position: " . $conn->error;
            $message_type = "danger";
        }
    }
}

// Toggle position status (open/close)
if (isset($_GET['toggle_status'])) {
    $position_id = (int)$_GET['toggle_status'];
    
    $query = "UPDATE positions SET status = IF(status = 'open', 'closed', 'open') 
              WHERE position_id = ? AND election_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('ii', $position_id, $election_id);
    
    if ($stmt->execute()) {
        $message = "Position status updated!";
        $message_type = "success";
    }
}

// Get statistics
$stats = ['total_positions' => 0, 'open_positions' => 0, 'total_candidates' => 0];
if ($election_id > 0) {
    $stats_query = "SELECT 
        (SELECT COUNT(*) FROM positions WHERE election_id = ?) as total_positions,
        (SELECT COUNT(*) FROM positions WHERE election_id = ? AND status = 'open') as open_positions,
        (SELECT COUNT(*) FROM candidates c 
         JOIN positions p ON c.position_id = p.position_id 
         WHERE p.election_id = ?) as total_candidates";
    $stmt = $conn->prepare($stats_query);
    $stmt->bind_param('iii', $election_id, $election_id, $election_id);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
}

// Get all positions with candidate counts - FIXED
$positions = null;
$candidates_by_position = [];

if ($election_id > 0) {
    $positions_query = "SELECT 
        p.*,
        (SELECT COUNT(*) FROM candidates WHERE position_id = p.position_id AND status = 'approved') as candidate_count
    FROM positions p
    WHERE p.election_id = ?
    ORDER BY p.display_order, p.title";
    
    $stmt = $conn->prepare($positions_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $positions = $stmt->get_result();
    
    // Get candidates for each position (for the chips) - FIXED
    if ($positions && $positions->num_rows > 0) {
        // Reset pointer to fetch all positions
        $positions->data_seek(0);
        while ($row = $positions->fetch_assoc()) {
            $pos_id = $row['position_id'];
            
            $cand_query = "SELECT u.first_name, u.last_name, u.profile_image 
                           FROM candidates c 
                           JOIN users u ON c.user_id = u.user_id 
                           WHERE c.position_id = ? AND c.status = 'approved' 
                           ORDER BY c.created_at 
                           LIMIT 3";
            $cand_stmt = $conn->prepare($cand_query);
            $cand_stmt->bind_param('i', $pos_id);
            $cand_stmt->execute();
            $cand_result = $cand_stmt->get_result();
            
            $candidates_by_position[$pos_id] = [];
            while ($cand_row = $cand_result->fetch_assoc()) {
                $candidates_by_position[$pos_id][] = $cand_row;
            }
        }
        // Reset positions pointer for the HTML table loop
        $positions->data_seek(0);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Positions</title>

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Google Font: Plus Jakarta Sans -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: #f0f4fb;
      color: #1e293b;
    }

    /* ---- Sidebar (responsive) ---- */
    .sidebar {
      height: 100vh;
      width: 280px;
      position: fixed;
      left: 0;
      top: 0;
      background: linear-gradient(180deg, #0a1e3f 0%, #0f2a52 100%);
      border-right: 1px solid rgba(255,255,255,0.06);
      padding: 2rem 1rem;
      box-shadow: 8px 0 20px rgba(0,20,50,0.15);
      z-index: 1040;
      transition: all 0.3s ease;
    }

    .sidebar .logo-area {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 2.8rem;
      padding-left: 12px;
    }

    .sidebar .logo-icon {
      background: #3b82f6;
      width: 42px;
      height: 42px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .sidebar .logo-icon svg {
      width: 26px;
      height: 26px;
      fill: white;
    }

    .sidebar .logo-text {
      font-size: 1.5rem;
      font-weight: 800;
      letter-spacing: -0.5px;
      color: white;
      line-height: 1.2;
      white-space: nowrap;
    }
    .sidebar .logo-text span {
      font-weight: 400;
      font-size: 0.75rem;
      color: #a5b4fc;
      display: block;
    }

    .sidebar a {
      color: rgba(255,255,255,0.75);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 14px 18px;
      margin: 6px 0;
      border-radius: 16px;
      font-weight: 500;
      font-size: 1rem;
      transition: all 0.2s ease;
      white-space: nowrap;
    }

    .sidebar a i { font-size: 1.4rem; width: 28px; color: #94a3b8; transition: 0.2s; flex-shrink: 0; }
    .sidebar a:hover {
      background: rgba(255,255,255,0.08);
      color: white;
    }
    .sidebar a:hover i { color: #facc15; }
    .sidebar a.active {
      background: rgba(59,130,246,0.25);
      color: white;
      border-left: 4px solid #3b82f6;
    }
    .sidebar a.active i { color: #3b82f6; }

    .sidebar a.logout-link {
      margin-top: 2.5rem;
      border-top: 1px solid rgba(255,255,255,0.1);
      border-radius: 0;
      padding-top: 24px;
      color: #f87171;
    }
    .sidebar a.logout-link i { color: #f87171; }

    /* ---- MAIN content (responsive margin) ---- */
    .main {
      margin-left: 280px;
      padding: 2rem 2.5rem;
      transition: margin-left 0.3s ease;
    }

    /* Mobile sidebar */
    @media (max-width: 1000px) {
      .sidebar {
        width: 90px;
      }
      .sidebar .logo-text {
        display: none;
      }
      .sidebar a span {
        display: none;
      }
      .sidebar a {
        justify-content: center;
        padding: 14px 0;
      }
      .sidebar a i {
        margin: 0;
      }
      .main {
        margin-left: 90px;
        padding: 1.5rem;
      }
    }

    @media (max-width: 768px) {
      .main {
        margin-left: 0;
        padding: 1rem;
      }
      .sidebar {
        transform: translateX(-100%);
        z-index: 1050;
      }
      .sidebar.show {
        transform: translateX(0);
      }
      .mobile-toggle {
        display: block !important;
      }
    }

    .mobile-toggle {
      display: none;
      position: fixed;
      top: 1rem;
      left: 1rem;
      z-index: 1060;
      background: #0f2a52;
      color: white;
      border: none;
      border-radius: 50%;
      width: 48px;
      height: 48px;
      font-size: 1.5rem;
      cursor: pointer;
      box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }

    /* Top bar */
    .top-bar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 20px;
      margin-bottom: 2rem;
    }
    
    .page-title h2 {
      font-weight: 800;
      color: #0f2a52;
      margin: 0;
      font-size: clamp(1.5rem, 4vw, 2rem);
    }
    
    .profile-pulse {
      display: flex;
      align-items: center;
      gap: 20px;
      flex-wrap: wrap;
    }
    
    .avatar {
      display: flex;
      align-items: center;
      gap: 8px;
      background: white;
      padding: 8px 18px 8px 12px;
      border-radius: 100px;
      border: 1px solid #e9eef3;
    }
    .avatar img {
      width: 38px;
      height: 38px;
      border-radius: 40px;
      object-fit: cover;
    }
    .avatar span { font-weight: 600; color: #1e293b; }

    /* Election selector */
    .election-selector {
      background: white;
      border-radius: 60px;
      padding: 0.5rem 1.5rem;
      border: 1px solid #e2e8f0;
      font-weight: 600;
      color: #0f2a52;
      min-width: 200px;
    }

    /* Stats cards */
    .stat-card-small {
      background: white;
      border-radius: 24px;
      padding: 1.5rem;
      box-shadow: 0 12px 28px -12px #b3c7e3;
      height: 100%;
      transition: transform 0.2s;
    }
    .stat-card-small:hover {
      transform: translateY(-5px);
    }
    .stat-number-medium {
      font-size: clamp(1.8rem, 4vw, 2.2rem);
      font-weight: 800;
      color: #0f2a52;
      line-height: 1.2;
    }

    .badge-position {
      padding: 6px 16px;
      border-radius: 40px;
      font-weight: 600;
      font-size: 0.8rem;
      background: #e9effa;
      color: #2563eb;
      display: inline-block;
    }
    .badge-open {
      background: #dcfce7;
      color: #166534;
    }
    .badge-closed {
      background: #fee2e2;
      color: #991b1b;
    }
    .badge-pending {
      background: #fef3c7;
      color: #92400e;
    }

    /* Table card */
    .table-card {
      background: white;
      border-radius: 32px;
      padding: 2rem;
      box-shadow: 0 20px 35px -18px #94a3b880;
      margin-bottom: 2rem;
      overflow-x: auto;
    }

    .section-header {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 15px;
      margin-bottom: 2rem;
    }
    .section-header h5 {
      font-weight: 800;
      font-size: clamp(1.3rem, 3vw, 1.6rem);
      color: #0f2a52;
      margin: 0;
    }

    /* Table responsive */
    .table {
      min-width: 800px;
    }
    
    @media (max-width: 900px) {
      .table-card {
        padding: 1rem;
      }
    }

    .table thead th {
      background: transparent;
      color: #4b5a74;
      font-weight: 600;
      text-transform: uppercase;
      font-size: 0.75rem;
      letter-spacing: 0.5px;
      border-bottom: 2px solid #e9edf5;
    }
    .table td {
      padding: 1.2rem 0.5rem;
      vertical-align: middle;
      border-bottom: 1px solid #f0f4fc;
    }

    .btn-outline-primary-custom {
      border: 1px solid #cbd5e1;
      border-radius: 40px;
      padding: 0.4rem 1.5rem;
      font-weight: 600;
      color: #334155;
      background: white;
      transition: all 0.2s;
    }
    .btn-outline-primary-custom:hover {
      background: #f0f6ff;
      border-color: #3b82f6;
    }

    .btn-icon-circle {
      width: 38px;
      height: 38px;
      border-radius: 40px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: white;
      border: 1px solid #e2e8f0;
      color: #475569;
      margin: 0 4px;
      transition: 0.1s;
    }
    .btn-icon-circle:hover:not(:disabled) {
      background: #f1f5f9;
      border-color: #94a3b8;
    }
    .btn-icon-circle:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }

    .candidate-chip {
      background: #f8fafc;
      border-radius: 40px;
      padding: 6px 16px 6px 12px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      border: 1px solid #e2e8f0;
      font-weight: 500;
      font-size: 0.9rem;
      white-space: nowrap;
    }
    .candidate-chip img {
      width: 26px;
      height: 26px;
      border-radius: 26px;
      object-fit: cover;
    }

    /* Modal */
    .modal-content-modern {
      border: none;
      border-radius: 32px;
      padding: 1.2rem 1.5rem 2rem;
      background: white;
    }
    .modal-content-modern input, 
    .modal-content-modern select,
    .modal-content-modern textarea {
      border-radius: 60px;
      background: #f8fafc;
      border: 1px solid #dee7f2;
      padding: 12px 20px;
    }
    .modal-content-modern textarea {
      border-radius: 24px;
    }

    /* Alert messages */
    .alert-custom {
      border-radius: 60px;
      padding: 1rem 1.5rem;
      margin-bottom: 1.5rem;
    }

    /* Background decoration */
    .bg-decoration {
      position: fixed;
      bottom: 0;
      right: 0;
      width: 500px;
      height: 500px;
      opacity: 0.15;
      pointer-events: none;
      z-index: 1;
    }
  </style>
</head>
<body>

<!-- Mobile menu toggle -->
<button class="mobile-toggle" onclick="toggleSidebar()">
  <i class="bi bi-list"></i>
</button>

<!-- Background SVG -->
<div class="bg-decoration">
  <svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
    <path fill="#3b82f6" d="M53.6,-72.8C69.2,-64.9,81.5,-48.5,86.1,-30.1C90.8,-11.8,87.7,8.6,77.9,24.5C68.1,40.5,51.6,52.1,34.2,60.9C16.8,69.7,-1.5,75.8,-18.7,72.1C-35.9,68.4,-52,55,-63.9,37.7C-75.8,20.5,-83.5,-0.6,-77.5,-18.4C-71.5,-36.2,-51.7,-50.7,-33.5,-59.2C-15.3,-67.7,1.4,-70.2,20.3,-69.9C39.2,-69.6,53.6,-72.8,53.6,-72.8Z" transform="translate(120 120)" />
  </svg>
</div>

<!-- Sidebar -->
<div class="sidebar" id="sidebar">
  <div class="logo-area">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 4c1.1 0 2 .9 2 2s-.9 2-2 2-2-.9-2-2 .9-2 2-2zm0 13c-2.33 0-4.31-1.46-5.11-3.5h10.22c-.8 2.04-2.78 3.5-5.11 3.5z"/></svg>
    </div>
    <div class="logo-text">VistaElect<span>admin</span></div>
  </div>
  <a href="admin-dashboard.php"><i class="bi bi-speedometer2"></i> <span>Dashboard</span></a>
  <a href="candidates.php"><i class="bi bi-people-fill"></i> <span>Candidates</span></a>
  <a href="#" class="active"><i class="bi bi-list-check"></i> <span>Positions</span></a>
  <a href="results.php"><i class="bi bi-bar-chart-steps"></i> <span>Results</span></a>
  <a href="logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i> <span>Logout</span></a>
</div>

<!-- Main Content -->
<div class="main">
  <!-- Top bar -->
  <div class="top-bar">
    <div class="page-title">
      <h2>Positions & Roles</h2>
      <div class="breadcrumb">
        <span class="me-2">🏠</span> Dashboard / <span class="fw-semibold">Positions</span>
      </div>
    </div>
    
    <div class="profile-pulse">
      <!-- Election selector -->
      <select class="election-selector" onchange="changeElection(this.value)">
        <option value="">Select Election</option>
        <?php foreach ($elections as $election): ?>
          <option value="<?php echo $election['election_id']; ?>" 
                  <?php echo $election_id == $election['election_id'] ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($election['title']); ?> 
            (<?php echo ucfirst($election['status']); ?>)
          </option>
        <?php endforeach; ?>
      </select>
      
      <div class="notification-badge"><i class="bi bi-bell-fill"></i></div>
      <div class="avatar">
        <img src="<?php echo htmlspecialchars($user['profile_image'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop'); ?>" alt="admin">
        <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
      </div>
    </div>
  </div>

  <!-- Alert Messages -->
  <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?> alert-custom alert-dismissible fade show" role="alert">
      <i class="bi bi-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>-fill me-2"></i>
      <?php echo $message; ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- Stats Cards -->
  <div class="row g-4 mb-5">
    <div class="col-md-4">
      <div class="stat-card-small d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Total positions</span>
          <div class="stat-number-medium"><?php echo $stats['total_positions'] ?? 0; ?></div>
          <span class="badge-position mt-2">
            <i class="bi bi-grid-3x3-gap-fill me-1"></i>
            in this election
          </span>
        </div>
        <i class="bi bi-grid-3x3-gap-fill fs-1 text-primary opacity-25"></i>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card-small d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Open positions</span>
          <div class="stat-number-medium"><?php echo $stats['open_positions'] ?? 0; ?></div>
          <span class="badge-position badge-open mt-2">
            <i class="bi bi-unlock me-1"></i> accepting candidates
          </span>
        </div>
        <i class="bi bi-door-open-fill fs-1 text-success opacity-25"></i>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card-small d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Total candidates</span>
          <div class="stat-number-medium"><?php echo $stats['total_candidates'] ?? 0; ?></div>
          <span class="badge-position mt-2">
            <i class="bi bi-person-badge me-1"></i> across all roles
          </span>
        </div>
        <i class="bi bi-people-fill fs-1 text-warning opacity-25"></i>
      </div>
    </div>
  </div>

  <!-- Positions Table -->
  <div class="table-card">
    <div class="section-header">
      <h5><i class="bi bi-briefcase-fill me-2" style="color:#2563eb;"></i> Manage positions</h5>
      <button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addPositionModal">
        <i class="bi bi-plus-lg me-2"></i>New position
      </button>
    </div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>Position title</th>
            <th>Candidates</th>
            <th>Max candidates</th>
            <th>Display order</th>
            <th>Status</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$positions || $positions->num_rows === 0): ?>
            <tr>
              <td colspan="6" class="text-center py-5 text-muted">
                <i class="bi bi-inbox fs-1 d-block mb-3"></i>
                No positions found for this election.<br>
                Click "New position" to create one.
              </td>
            </tr>
          <?php else: ?>
            <?php while ($position = $positions->fetch_assoc()): ?>
            <tr>
              <td class="fw-bold fs-6"><?php echo htmlspecialchars($position['title']); ?></td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <?php 
                  $pos_id = $position['position_id'];
                  if (isset($candidates_by_position[$pos_id]) && !empty($candidates_by_position[$pos_id])):
                      foreach ($candidates_by_position[$pos_id] as $candidate): 
                  ?>
                    <span class="candidate-chip">
                      <img src="<?php echo htmlspecialchars($candidate['profile_image'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop'); ?>" alt="">
                      <?php echo htmlspecialchars($candidate['first_name'] . ' ' . substr($candidate['last_name'], 0, 1) . '.'); ?>
                    </span>
                  <?php 
                      endforeach;
                  endif;
                  
                  if ($position['candidate_count'] > 3): 
                  ?>
                    <span class="badge bg-light text-dark rounded-pill p-2 px-3">
                      +<?php echo $position['candidate_count'] - 3; ?> more
                    </span>
                  <?php elseif ($position['candidate_count'] == 0): ?>
                    <span class="text-muted small">No candidates</span>
                  <?php endif; ?>
                </div>
              </td>
              <td><?php echo $position['max_candidates']; ?></td>
              <td><?php echo $position['display_order']; ?></td>
              <td>
                <?php 
                $status_class = '';
                $status_icon = '';
                if ($position['status'] === 'open') {
                    $status_class = 'badge-open';
                    $status_icon = 'bi-check-circle';
                } elseif ($position['status'] === 'closed') {
                    $status_class = 'badge-closed';
                    $status_icon = 'bi-lock';
                } else {
                    $status_class = 'badge-pending';
                    $status_icon = 'bi-clock-history';
                }
                ?>
                <span class="badge-position <?php echo $status_class; ?>">
                  <i class="bi <?php echo $status_icon; ?> me-1"></i>
                  <?php echo ucfirst($position['status']); ?>
                </span>
              </td>
              <td class="text-end">
                <a href="?toggle_status=<?php echo $position['position_id']; ?>&election_id=<?php echo $election_id; ?>" 
                   class="btn-icon-circle" title="Toggle status">
                  <i class="bi bi-arrow-repeat"></i>
                </a>
                <button class="btn-icon-circle" title="Edit" 
                        onclick='editPosition(<?php echo json_encode($position); ?>)'>
                  <i class="bi bi-pencil"></i>
                </button>
                <a href="candidates.php?position_id=<?php echo $position['position_id']; ?>" 
                   class="btn-icon-circle" title="View candidates">
                  <i class="bi bi-person-plus"></i>
                </a>
                <a href="?delete=<?php echo $position['position_id']; ?>&election_id=<?php echo $election_id; ?>" 
                   class="btn-icon-circle" title="Delete" 
                   onclick="return confirm('Are you sure you want to delete this position? This action cannot be undone.')">
                  <i class="bi bi-trash3"></i>
                </a>
              </td>
            </tr>
            <?php endwhile; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Table Footer -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-3">
      <span class="text-muted small">
        <i class="bi bi-info-circle-fill me-1"></i> 
        <?php echo $positions ? $positions->num_rows : 0; ?> positions displayed
      </span>
      <div class="d-flex gap-2">
        <button class="btn btn-outline-primary-custom" onclick="window.print()">
          <i class="bi bi-printer"></i> Print
        </button>
        <a href="export-positions.php?election_id=<?php echo $election_id; ?>" 
           class="btn btn-outline-primary-custom">
          <i class="bi bi-file-spreadsheet"></i> Export
        </a>
      </div>
    </div>
  </div>

  <!-- Quick Actions -->
  <div class="d-flex flex-wrap gap-3">
    <button class="btn btn-outline-secondary rounded-pill px-4" onclick="reorderPositions()">
      <i class="bi bi-arrow-up-short"></i> Reorder priority
    </button>
    <a href="?archive_closed=1&election_id=<?php echo $election_id; ?>" 
       class="btn btn-outline-danger rounded-pill px-4"
       onclick="return confirm('Archive all closed positions?')">
      <i class="bi bi-cloud-arrow-down"></i> Archive closed
    </a>
  </div>
</div>

<!-- ADD POSITION MODAL -->
<div class="modal fade" id="addPositionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content modal-content-modern">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold" style="color:#0f2a52;"><i class="bi bi-briefcase-fill me-2"></i>Create new position</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <label class="fw-semibold mb-1 ms-1">Position title</label>
          <input type="text" name="title" class="form-control mb-3" placeholder="e.g. Vice Captain" required>
          
          <label class="fw-semibold mb-1 ms-1">Description</label>
          <textarea name="description" class="form-control mb-3" rows="2" placeholder="Brief description of the role"></textarea>
          
          <div class="row g-3">
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Max candidates</label>
              <input type="number" name="max_candidates" class="form-control" value="1" min="1" required>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Display order</label>
              <input type="number" name="display_order" class="form-control" value="0" min="0">
            </div>
            <div class="col-md-12">
              <label class="fw-semibold mb-1 ms-1">Status</label>
              <select name="status" class="form-select">
                <option value="open">Open</option>
                <option value="pending">Pending</option>
                <option value="closed">Closed</option>
              </select>
            </div>
          </div>
          <div class="mt-4 d-grid">
            <button type="submit" name="add_position" class="btn btn-primary rounded-pill py-2 fw-bold">
              Add position
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- EDIT POSITION MODAL -->
<div class="modal fade" id="editPositionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content modal-content-modern">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold" style="color:#0f2a52;"><i class="bi bi-pencil-square me-2"></i>Edit position</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <input type="hidden" name="position_id" id="edit_position_id">
          
          <label class="fw-semibold mb-1 ms-1">Position title</label>
          <input type="text" name="title" id="edit_title" class="form-control mb-3" required>
          
          <label class="fw-semibold mb-1 ms-1">Description</label>
          <textarea name="description" id="edit_description" class="form-control mb-3" rows="2"></textarea>
          
          <div class="row g-3">
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Max candidates</label>
              <input type="number" name="max_candidates" id="edit_max_candidates" class="form-control" min="1" required>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Display order</label>
              <input type="number" name="display_order" id="edit_display_order" class="form-control" min="0">
            </div>
            <div class="col-md-12">
              <label class="fw-semibold mb-1 ms-1">Status</label>
              <select name="status" id="edit_status" class="form-select">
                <option value="open">Open</option>
                <option value="pending">Pending</option>
                <option value="closed">Closed</option>
              </select>
            </div>
          </div>
          <div class="mt-4 d-flex gap-2">
            <button type="submit" name="edit_position" class="btn btn-primary w-100 rounded-pill">Save changes</button>
            <button type="button" class="btn btn-outline-danger rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Mobile sidebar toggle
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}

// Change election
function changeElection(electionId) {
    if (electionId) {
        window.location.href = 'positions.php?election_id=' + electionId;
    }
}

// Edit position - populate modal
function editPosition(position) {
    document.getElementById('edit_position_id').value = position.position_id;
    document.getElementById('edit_title').value = position.title;
    document.getElementById('edit_description').value = position.description || '';
    document.getElementById('edit_max_candidates').value = position.max_candidates;
    document.getElementById('edit_display_order').value = position.display_order;
    document.getElementById('edit_status').value = position.status;
    
    new bootstrap.Modal(document.getElementById('editPositionModal')).show();
}

// Reorder positions
function reorderPositions() {
    alert('Drag and drop reordering will be implemented here. You can use a library like SortableJS.');
}

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const toggle = document.querySelector('.mobile-toggle');
    
    if (window.innerWidth <= 768) {
        if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
            sidebar.classList.remove('show');
        }
    }
});

// Auto-hide alerts after 5 seconds
setTimeout(function() {
    document.querySelectorAll('.alert').forEach(function(alert) {
        if (alert) {
            bootstrap.Alert.getOrCreateInstance(alert).close();
        }
    });
}, 5000);
</script>

</body>
</html>