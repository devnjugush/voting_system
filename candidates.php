<?php
// candidates.php - Admin Candidates Management Page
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
$position_filter = isset($_GET['position_id']) ? (int)$_GET['position_id'] : 0;
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$search_query = isset($_GET['search']) ? sanitize($_GET['search']) : '';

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

// Get all positions for this election (for filters and dropdowns)
$positions_list = [];
if ($election_id > 0) {
    $positions_query = "SELECT position_id, title FROM positions WHERE election_id = ? ORDER BY display_order";
    $stmt = $conn->prepare($positions_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $positions_result = $stmt->get_result();
    while ($row = $positions_result->fetch_assoc()) {
        $positions_list[] = $row;
    }
}

// Handle form submissions
$message = '';
$message_type = '';

// Add new candidate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_candidate'])) {
    $student_id = (int)$_POST['student_id'];
    $position_id = (int)$_POST['position_id'];
    $manifesto = sanitize($_POST['manifesto']);
    $photo_url = sanitize($_POST['photo_url']);
    $status = sanitize($_POST['status']);
    
    // Check if student exists and is a student
    $check_student = "SELECT user_id FROM users WHERE user_id = ? AND role = 'student'";
    $stmt = $conn->prepare($check_student);
    $stmt->bind_param('i', $student_id);
    $stmt->execute();
    $student_result = $stmt->get_result();
    
    if ($student_result->num_rows === 0) {
        $message = "Invalid student ID or user is not a student.";
        $message_type = "danger";
    } else {
        // Check if already a candidate for this position
        $check_candidate = "SELECT candidate_id FROM candidates WHERE position_id = ? AND user_id = ?";
        $stmt = $conn->prepare($check_candidate);
        $stmt->bind_param('ii', $position_id, $student_id);
        $stmt->execute();
        $candidate_result = $stmt->get_result();
        
        if ($candidate_result->num_rows > 0) {
            $message = "This student is already a candidate for this position.";
            $message_type = "danger";
        } else {
            // Insert new candidate
            $insert_query = "INSERT INTO candidates (position_id, user_id, manifesto, photo_url, status, approved_by, approved_at) 
                            VALUES (?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $conn->prepare($insert_query);
            $stmt->bind_param('iisssi', $position_id, $student_id, $manifesto, $photo_url, $status, $user_id);
            
            if ($stmt->execute()) {
                $candidate_id = $conn->insert_id;
                $message = "Candidate added successfully!";
                $message_type = "success";
                logAction($conn, $user_id, 'add_candidate', "Added candidate ID: $candidate_id");
            } else {
                $message = "Error adding candidate: " . $conn->error;
                $message_type = "danger";
            }
        }
    }
}

// Edit candidate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_candidate'])) {
    $candidate_id = (int)$_POST['candidate_id'];
    $position_id = (int)$_POST['position_id'];
    $manifesto = sanitize($_POST['manifesto']);
    $photo_url = sanitize($_POST['photo_url']);
    $status = sanitize($_POST['status']);
    
    $update_query = "UPDATE candidates SET position_id = ?, manifesto = ?, photo_url = ?, status = ? 
                    WHERE candidate_id = ?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param('isssi', $position_id, $manifesto, $photo_url, $status, $candidate_id);
    
    if ($stmt->execute()) {
        $message = "Candidate updated successfully!";
        $message_type = "success";
        logAction($conn, $user_id, 'edit_candidate', "Edited candidate ID: $candidate_id");
    } else {
        $message = "Error updating candidate: " . $conn->error;
        $message_type = "danger";
    }
}

// Delete candidate
if (isset($_GET['delete'])) {
    $candidate_id = (int)$_GET['delete'];
    
    // Check if candidate has votes
    $check_votes = "SELECT COUNT(*) as count FROM votes WHERE candidate_id = ?";
    $stmt = $conn->prepare($check_votes);
    $stmt->bind_param('i', $candidate_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    if ($result['count'] > 0) {
        $message = "Cannot delete candidate with existing votes. You can change status to 'withdrawn' instead.";
        $message_type = "warning";
    } else {
        $delete_query = "DELETE FROM candidates WHERE candidate_id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param('i', $candidate_id);
        
        if ($stmt->execute()) {
            $message = "Candidate deleted successfully!";
            $message_type = "success";
            logAction($conn, $user_id, 'delete_candidate', "Deleted candidate ID: $candidate_id");
        } else {
            $message = "Error deleting candidate: " . $conn->error;
            $message_type = "danger";
        }
    }
}

// Toggle candidate status (approve/reject)
if (isset($_GET['toggle_status'])) {
    $candidate_id = (int)$_GET['toggle_status'];
    $new_status = sanitize($_GET['set_status']);
    
    $valid_statuses = ['pending', 'approved', 'rejected', 'withdrawn'];
    if (in_array($new_status, $valid_statuses)) {
        $update_query = "UPDATE candidates SET status = ?, approved_by = ?, approved_at = NOW() 
                        WHERE candidate_id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param('sii', $new_status, $user_id, $candidate_id);
        
        if ($stmt->execute()) {
            $message = "Candidate status updated to $new_status!";
            $message_type = "success";
            logAction($conn, $user_id, 'toggle_candidate_status', "Changed candidate $candidate_id to $new_status");
        }
    }
}

// Get statistics
$stats = [
    'total_candidates' => 0,
    'active_candidates' => 0,
    'pending_candidates' => 0,
    'positions_to_fill' => 0,
    'open_positions' => 0
];

if ($election_id > 0) {
    $stats_query = "SELECT 
        (SELECT COUNT(*) FROM candidates c 
         JOIN positions p ON c.position_id = p.position_id 
         WHERE p.election_id = ?) as total_candidates,
        (SELECT COUNT(*) FROM candidates c 
         JOIN positions p ON c.position_id = p.position_id 
         WHERE p.election_id = ? AND c.status = 'approved') as active_candidates,
        (SELECT COUNT(*) FROM candidates c 
         JOIN positions p ON c.position_id = p.position_id 
         WHERE p.election_id = ? AND c.status = 'pending') as pending_candidates,
        (SELECT COUNT(*) FROM positions WHERE election_id = ?) as positions_to_fill,
        (SELECT COUNT(*) FROM positions WHERE election_id = ? AND status = 'open') as open_positions";
    $stmt = $conn->prepare($stats_query);
    $stmt->bind_param('iiiii', $election_id, $election_id, $election_id, $election_id, $election_id);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();
}

// Get candidates with filters
$candidates_query = "SELECT 
    c.candidate_id,
    c.manifesto,
    c.photo_url as candidate_photo,
    c.status,
    c.created_at,
    c.approved_at,
    u.user_id,
    u.first_name,
    u.last_name,
    u.email,
    u.profile_image as user_photo,
    p.position_id,
    p.title as position_title,
    p.election_id,
    e.title as election_title,
    COUNT(v.vote_id) as vote_count
FROM candidates c
JOIN users u ON c.user_id = u.user_id
JOIN positions p ON c.position_id = p.position_id
JOIN elections e ON p.election_id = e.election_id
LEFT JOIN votes v ON c.candidate_id = v.candidate_id
WHERE e.election_id = ?";

$params = [$election_id];
$types = "i";

// Apply position filter
if ($position_filter > 0) {
    $candidates_query .= " AND p.position_id = ?";
    $params[] = $position_filter;
    $types .= "i";
}

// Apply status filter
if (!empty($status_filter)) {
    $candidates_query .= " AND c.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

// Apply search filter
if (!empty($search_query)) {
    $candidates_query .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $search_term = "%$search_query%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "sss";
}

$candidates_query .= " GROUP BY c.candidate_id ORDER BY c.created_at DESC";

$stmt = $conn->prepare($candidates_query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$candidates = $stmt->get_result();

// Get all students for dropdown (in add modal)
$students_query = "SELECT user_id, first_name, last_name, email FROM users WHERE role = 'student' ORDER BY first_name";
$students = $conn->query($students_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Candidates</title>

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

    /* Sidebar */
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

    /* Main content */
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
    .stat-card-candidate {
      background: white;
      border-radius: 26px;
      padding: 1.5rem 1.8rem;
      box-shadow: 0 15px 28px -14px #b0c6da;
      height: 100%;
      transition: transform 0.2s;
    }
    .stat-card-candidate:hover {
      transform: translateY(-5px);
    }
    .stat-number-lg {
      font-size: clamp(2rem, 4vw, 2.5rem);
      font-weight: 800;
      color: #0f2a52;
      line-height: 1.2;
    }

    /* Filter bar */
    .filter-bar {
      background: white;
      border-radius: 60px;
      padding: 0.4rem;
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
      box-shadow: 0 8px 18px -12px #99aec6;
      border: 1px solid #e2ebf6;
    }
    .filter-bar select, .filter-bar input {
      border: none;
      background: transparent;
      font-weight: 500;
      color: #1e293b;
      padding: 0.5rem 1rem;
      border-right: 2px solid #e9edf5;
      border-radius: 0;
      min-width: 140px;
    }
    .filter-bar input {
      flex: 2;
      min-width: 200px;
    }
    .filter-bar .btn-search {
      background: #2563eb;
      border-radius: 40px;
      padding: 0.6rem 2rem;
      font-weight: 600;
      color: white;
      border: none;
      margin-left: auto;
    }
    .filter-bar .btn-reset {
      background: #f1f5f9;
      border-radius: 40px;
      padding: 0.6rem 1.5rem;
      font-weight: 600;
      color: #475569;
      border: 1px solid #cbd5e1;
      text-decoration: none;
    }

    /* Candidate grid card */
    .candidate-grid-card {
      background: white;
      border-radius: 32px;
      padding: 1.8rem;
      box-shadow: 0 20px 35px -18px #8fa3c0;
      margin-bottom: 2rem;
    }

    .candidate-profile {
      display: flex;
      align-items: center;
      gap: 20px;
      padding: 1.5rem 0;
      border-bottom: 1px solid #f0f5ff;
      flex-wrap: wrap;
    }
    
    @media (max-width: 768px) {
      .candidate-profile {
        flex-direction: column;
        align-items: flex-start;
      }
      .action-group {
        margin-left: 0;
        width: 100%;
        justify-content: flex-end;
      }
    }

    .candidate-avatar-lg {
      width: 70px;
      height: 70px;
      border-radius: 70px;
      background-size: cover;
      background-position: center;
      border: 3px solid white;
      box-shadow: 0 6px 14px rgba(0,40,80,0.15);
      flex-shrink: 0;
    }

    .candidate-info {
      flex: 1;
      min-width: 250px;
    }
    .candidate-info h4 {
      font-weight: 800;
      color: #0b2a4f;
      margin-bottom: 4px;
    }
    .position-tag {
      background: #e9effa;
      color: #2563eb;
      border-radius: 40px;
      padding: 4px 16px;
      font-size: 0.8rem;
      font-weight: 700;
      display: inline-block;
    }
    .candidate-meta {
      display: flex;
      gap: 24px;
      margin-top: 8px;
      color: #475569;
      flex-wrap: wrap;
    }
    .candidate-meta i { margin-right: 5px; color: #3b82f6; }

    .action-group {
      display: flex;
      gap: 10px;
      align-items: center;
      flex-wrap: wrap;
    }
    
    .btn-icon-round {
      width: 44px;
      height: 44px;
      border-radius: 44px;
      background: white;
      border: 1px solid #dee8f2;
      color: #334155;
      font-size: 1.2rem;
      transition: 0.1s;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
    }
    .btn-icon-round:hover {
      background: #f0f6ff;
      border-color: #2563eb;
      color: #2563eb;
    }

    .badge-candidate-status {
      font-weight: 600;
      padding: 6px 18px;
      border-radius: 40px;
      font-size: 0.8rem;
    }
    .badge-approved {
      background: #dcfce7;
      color: #166534;
    }
    .badge-pending {
      background: #fff3cd;
      color: #856404;
    }
    .badge-rejected {
      background: #fee2e2;
      color: #991b1b;
    }
    .badge-withdrawn {
      background: #e5e7eb;
      color: #4b5563;
    }

    /* Alert messages */
    .alert-custom {
      border-radius: 60px;
      padding: 1rem 1.5rem;
      margin-bottom: 1.5rem;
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

    /* Pagination */
    .pagination {
      gap: 5px;
    }
    .page-link {
      border-radius: 50%;
      width: 40px;
      height: 40px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #475569;
      border: 1px solid #dee2e6;
    }
    .page-link.active {
      background: #2563eb;
      color: white;
      border-color: #2563eb;
    }
  </style>
</head>
<body>

<!-- Mobile menu toggle -->
<button class="mobile-toggle" onclick="toggleSidebar()">
  <i class="bi bi-list"></i>
</button>

<!-- Background decoration -->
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
  <a href="#" class="active"><i class="bi bi-people-fill"></i> <span>Candidates</span></a>
  <a href="positions.php"><i class="bi bi-list-check"></i> <span>Positions</span></a>
  <a href="results.php"><i class="bi bi-bar-chart-steps"></i> <span>Results</span></a>
  <a href="logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i> <span>Logout</span></a>
</div>

<!-- Main Content -->
<div class="main">
  <!-- Top bar -->
  <div class="top-bar">
    <div class="page-title">
      <h2>Candidates Directory</h2>
      <div class="breadcrumb">
        <span class="me-2">🏠</span> Dashboard / <span class="fw-semibold">Candidates</span>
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
    <div class="col-md-3">
      <div class="stat-card-candidate d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Total candidates</span>
          <div class="stat-number-lg"><?php echo $stats['total_candidates'] ?? 0; ?></div>
          <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill mt-2">
            <i class="bi bi-arrow-up"></i> across all positions
          </span>
        </div>
        <i class="bi bi-person-badge fs-1 text-primary opacity-25"></i>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card-candidate d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Active candidates</span>
          <div class="stat-number-lg"><?php echo $stats['active_candidates'] ?? 0; ?></div>
          <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill mt-2">
            <i class="bi bi-check-circle"></i> approved
          </span>
        </div>
        <i class="bi bi-person-check fs-1 text-success opacity-25"></i>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card-candidate d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Pending</span>
          <div class="stat-number-lg"><?php echo $stats['pending_candidates'] ?? 0; ?></div>
          <span class="badge bg-warning bg-opacity-15 text-warning px-3 py-2 rounded-pill mt-2">
            <i class="bi bi-clock-history"></i> awaiting review
          </span>
        </div>
        <i class="bi bi-hourglass-split fs-1 text-warning opacity-25"></i>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card-candidate d-flex align-items-center justify-content-between">
        <div>
          <span class="text-muted text-uppercase small fw-semibold">Positions</span>
          <div class="stat-number-lg"><?php echo $stats['positions_to_fill'] ?? 0; ?></div>
          <span class="badge bg-info bg-opacity-10 text-info px-3 py-2 rounded-pill mt-2">
            <i class="bi bi-briefcase"></i> <?php echo $stats['open_positions'] ?? 0; ?> open
          </span>
        </div>
        <i class="bi bi-grid-3x3-gap-fill fs-1 text-info opacity-25"></i>
      </div>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="" class="filter-bar mb-5">
    <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
    
    <select name="position_id" class="form-select" onchange="this.form.submit()">
      <option value="">All positions</option>
      <?php foreach ($positions_list as $position): ?>
        <option value="<?php echo $position['position_id']; ?>" 
                <?php echo $position_filter == $position['position_id'] ? 'selected' : ''; ?>>
          <?php echo htmlspecialchars($position['title']); ?>
        </option>
      <?php endforeach; ?>
    </select>
    
    <select name="status" class="form-select" onchange="this.form.submit()">
      <option value="">All status</option>
      <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
      <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
      <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
      <option value="withdrawn" <?php echo $status_filter === 'withdrawn' ? 'selected' : ''; ?>>Withdrawn</option>
    </select>
    
    <input type="text" name="search" class="form-control" placeholder="Search candidate..." 
           value="<?php echo htmlspecialchars($search_query); ?>">
    
    <button type="submit" class="btn btn-primary btn-search">
      <i class="bi bi-search me-2"></i>Find
    </button>
    
    <a href="?election_id=<?php echo $election_id; ?>" class="btn btn-reset">
      <i class="bi bi-x-circle"></i> Reset
    </a>
  </form>

  <!-- Candidates List -->
  <div class="candidate-grid-card">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
      <h5 class="fw-bold fs-3" style="color:#0f2a52;">
        <i class="bi bi-person-lines-fill me-2"></i> All Candidates
        <?php if ($candidates): ?>
          <span class="badge bg-primary rounded-pill fs-6"><?php echo $candidates->num_rows; ?></span>
        <?php endif; ?>
      </h5>
      <button class="btn btn-primary rounded-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#addCandidateModal">
        <i class="bi bi-plus-circle me-2"></i>Add Candidate
      </button>
    </div>

    <?php if ($candidates && $candidates->num_rows > 0): ?>
      <?php while ($candidate = $candidates->fetch_assoc()): 
        $photo = $candidate['candidate_photo'] ?? $candidate['user_photo'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop';
        $status_class = '';
        $status_icon = '';
        
        if ($candidate['status'] === 'approved') {
            $status_class = 'badge-approved';
            $status_icon = 'bi-check-circle-fill';
        } elseif ($candidate['status'] === 'pending') {
            $status_class = 'badge-pending';
            $status_icon = 'bi-clock-history';
        } elseif ($candidate['status'] === 'rejected') {
            $status_class = 'badge-rejected';
            $status_icon = 'bi-x-circle-fill';
        } else {
            $status_class = 'badge-withdrawn';
            $status_icon = 'bi-person-x-fill';
        }
      ?>
      <div class="candidate-profile">
        <div class="candidate-avatar-lg" style="background-image: url('<?php echo htmlspecialchars($photo); ?>');"></div>
        <div class="candidate-info">
          <h4><?php echo htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']); ?></h4>
          <span class="position-tag">
            <i class="bi bi-briefcase me-1"></i><?php echo htmlspecialchars($candidate['position_title']); ?>
          </span>
          <div class="candidate-meta">
            <span><i class="bi bi-envelope"></i> <?php echo htmlspecialchars($candidate['email']); ?></span>
            <span><i class="bi bi-bar-chart"></i> <?php echo $candidate['vote_count']; ?> votes</span>
            <span><i class="bi bi-calendar-check"></i> since <?php echo date('M j', strtotime($candidate['created_at'])); ?></span>
          </div>
        </div>
        <div class="action-group">
          <span class="badge-candidate-status <?php echo $status_class; ?>">
            <i class="bi <?php echo $status_icon; ?> me-1"></i> <?php echo ucfirst($candidate['status']); ?>
          </span>
          
          <!-- Status Actions -->
          <?php if ($candidate['status'] !== 'approved'): ?>
            <a href="?toggle_status=<?php echo $candidate['candidate_id']; ?>&set_status=approved&election_id=<?php echo $election_id; ?>" 
               class="btn-icon-round" title="Approve" onclick="return confirm('Approve this candidate?')">
              <i class="bi bi-check-lg"></i>
            </a>
          <?php endif; ?>
          
          <?php if ($candidate['status'] !== 'rejected'): ?>
            <a href="?toggle_status=<?php echo $candidate['candidate_id']; ?>&set_status=rejected&election_id=<?php echo $election_id; ?>" 
               class="btn-icon-round" title="Reject" onclick="return confirm('Reject this candidate?')">
              <i class="bi bi-x-lg"></i>
            </a>
          <?php endif; ?>
          
          <button class="btn-icon-round" title="Edit" 
                  onclick='editCandidate(<?php echo json_encode($candidate); ?>)'>
            <i class="bi bi-pencil"></i>
          </button>
          
          <a href="?delete=<?php echo $candidate['candidate_id']; ?>&election_id=<?php echo $election_id; ?>" 
             class="btn-icon-round" title="Delete" 
             onclick="return confirm('Are you sure you want to delete this candidate? This action cannot be undone.')">
            <i class="bi bi-trash3"></i>
          </a>
        </div>
      </div>
      <?php endwhile; ?>
      
      <!-- Pagination (simplified) -->
      <div class="d-flex justify-content-center mt-4">
        <nav>
          <ul class="pagination">
            <li class="page-item"><a class="page-link" href="#"><i class="bi bi-chevron-left"></i></a></li>
            <li class="page-item"><a class="page-link active" href="#">1</a></li>
            <li class="page-item"><a class="page-link" href="#">2</a></li>
            <li class="page-item"><a class="page-link" href="#">3</a></li>
            <li class="page-item"><a class="page-link" href="#"><i class="bi bi-chevron-right"></i></a></li>
          </ul>
        </nav>
      </div>
      
    <?php else: ?>
      <div class="text-center py-5">
        <i class="bi bi-person-x fs-1 text-muted"></i>
        <h5 class="mt-3 text-muted">No candidates found</h5>
        <p class="text-muted">Try adjusting your filters or add a new candidate.</p>
      </div>
    <?php endif; ?>
  </div>

  <!-- Bottom Actions -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 gap-3">
    <span class="text-muted small">
      <i class="bi bi-person-up me-1"></i> 
      <?php echo $stats['total_candidates'] ?? 0; ?> registered candidates, 
      <?php echo $stats['active_candidates'] ?? 0; ?> active
    </span>
    <div class="d-flex gap-2">
      <a href="export-candidates.php?election_id=<?php echo $election_id; ?>" 
         class="btn btn-outline-primary rounded-pill px-4">
        <i class="bi bi-download"></i> Export CSV
      </a>
      <button class="btn btn-outline-secondary rounded-pill px-4" onclick="window.print()">
        <i class="bi bi-printer"></i> Print
      </button>
    </div>
  </div>
</div>

<!-- ADD CANDIDATE MODAL -->
<div class="modal fade" id="addCandidateModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content modal-content-modern">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold" style="color:#0f2a52;"><i class="bi bi-person-plus-fill me-2"></i>Register New Candidate</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Select Student</label>
              <select name="student_id" class="form-select" required>
                <option value="">Choose student...</option>
                <?php if ($students): ?>
                  <?php while ($student = $students->fetch_assoc()): ?>
                    <option value="<?php echo $student['user_id']; ?>">
                      <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name'] . ' (' . $student['email'] . ')'); ?>
                    </option>
                  <?php endwhile; ?>
                <?php endif; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Position</label>
              <select name="position_id" class="form-select" required>
                <option value="">Choose position...</option>
                <?php foreach ($positions_list as $position): ?>
                  <option value="<?php echo $position['position_id']; ?>">
                    <?php echo htmlspecialchars($position['title']); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Status</label>
              <select name="status" class="form-select" required>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="withdrawn">Withdrawn</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Photo URL (optional)</label>
              <input type="text" name="photo_url" class="form-control" placeholder="https://...">
            </div>
            <div class="col-12">
              <label class="fw-semibold mb-1 ms-1">Manifesto / Short Bio</label>
              <textarea name="manifesto" class="form-control" rows="3" placeholder="Candidate's manifesto..."></textarea>
            </div>
          </div>
          <div class="mt-4 d-grid">
            <button type="submit" name="add_candidate" class="btn btn-primary rounded-pill py-2 fw-bold">
              Add Candidate
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- EDIT CANDIDATE MODAL -->
<div class="modal fade" id="editCandidateModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content modal-content-modern">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold" style="color:#0f2a52;"><i class="bi bi-pencil-square me-2"></i>Edit Candidate</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <input type="hidden" name="candidate_id" id="edit_candidate_id">
          
          <div class="row g-3">
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Position</label>
              <select name="position_id" id="edit_position_id" class="form-select" required>
                <?php foreach ($positions_list as $position): ?>
                  <option value="<?php echo $position['position_id']; ?>">
                    <?php echo htmlspecialchars($position['title']); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="fw-semibold mb-1 ms-1">Status</label>
              <select name="status" id="edit_status" class="form-select" required>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="withdrawn">Withdrawn</option>
              </select>
            </div>
            <div class="col-md-12">
              <label class="fw-semibold mb-1 ms-1">Photo URL (optional)</label>
              <input type="text" name="photo_url" id="edit_photo_url" class="form-control" placeholder="https://...">
            </div>
            <div class="col-12">
              <label class="fw-semibold mb-1 ms-1">Manifesto / Short Bio</label>
              <textarea name="manifesto" id="edit_manifesto" class="form-control" rows="3"></textarea>
            </div>
          </div>
          <div class="mt-4 d-flex gap-2">
            <button type="submit" name="edit_candidate" class="btn btn-primary w-100 rounded-pill">Update Candidate</button>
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
        window.location.href = 'candidates.php?election_id=' + electionId;
    }
}

// Edit candidate - populate modal
function editCandidate(candidate) {
    document.getElementById('edit_candidate_id').value = candidate.candidate_id;
    document.getElementById('edit_position_id').value = candidate.position_id;
    document.getElementById('edit_status').value = candidate.status;
    document.getElementById('edit_photo_url').value = candidate.candidate_photo || '';
    document.getElementById('edit_manifesto').value = candidate.manifesto || '';
    
    new bootstrap.Modal(document.getElementById('editCandidateModal')).show();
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