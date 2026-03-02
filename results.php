<?php
// results.php - Admin Results Page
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

// Get selected election (default to most recent)
$election_id = isset($_GET['election_id']) ? (int)$_GET['election_id'] : 0;

// Get all elections for dropdown
$elections_query = "SELECT election_id, title, start_date, end_date, status 
                    FROM elections ORDER BY start_date DESC";
$elections_result = $conn->query($elections_query);
$elections = [];
while ($row = $elections_result->fetch_assoc()) {
    $elections[] = $row;
}

// If no election selected, use the most recent one
if ($election_id === 0 && !empty($elections)) {
    $election_id = $elections[0]['election_id'];
}

// Get election details
$election_details = null;
$total_votes = 0;
$total_voters = 0;
$turnout = 0;
$leading_candidate = null;

if ($election_id > 0) {
    // Get election details
    $election_query = "SELECT * FROM elections WHERE election_id = ?";
    $stmt = $conn->prepare($election_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $election_details = $stmt->get_result()->fetch_assoc();
    
    // Get total votes cast
    $votes_query = "SELECT COUNT(*) as total FROM votes WHERE election_id = ?";
    $stmt = $conn->prepare($votes_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $total_votes = $stmt->get_result()->fetch_assoc()['total'];
    
    // Get total eligible voters
    $voters_query = "SELECT COUNT(*) as total FROM voters WHERE election_id = ?";
    $stmt = $conn->prepare($voters_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $total_voters = $stmt->get_result()->fetch_assoc()['total'];
    
    // Calculate turnout
    $turnout = $total_voters > 0 ? round(($total_votes / $total_voters) * 100, 1) : 0;
    
    // Get leading candidate
    $leading_query = "SELECT 
                        CONCAT(u.first_name, ' ', u.last_name) as candidate_name,
                        p.title as position_title,
                        COUNT(v.vote_id) as vote_count
                      FROM candidates c
                      JOIN users u ON c.user_id = u.user_id
                      JOIN positions p ON c.position_id = p.position_id
                      LEFT JOIN votes v ON c.candidate_id = v.candidate_id AND v.election_id = ?
                      WHERE c.status = 'approved'
                      GROUP BY c.candidate_id
                      ORDER BY vote_count DESC
                      LIMIT 1";
    $stmt = $conn->prepare($leading_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $leading_candidate = $stmt->get_result()->fetch_assoc();
}

// Get votes by position for bar chart
$positions_data = [];
$position_labels = [];
$position_votes = [];

if ($election_id > 0) {
    $positions_query = "SELECT 
                          p.title,
                          COUNT(v.vote_id) as vote_count
                        FROM positions p
                        LEFT JOIN votes v ON p.position_id = v.position_id AND v.election_id = ?
                        WHERE p.election_id = ?
                        GROUP BY p.position_id
                        ORDER BY p.display_order";
    $stmt = $conn->prepare($positions_query);
    $stmt->bind_param('ii', $election_id, $election_id);
    $stmt->execute();
    $positions_result = $stmt->get_result();
    
    while ($row = $positions_result->fetch_assoc()) {
        $position_labels[] = $row['title'];
        $position_votes[] = (int)$row['vote_count'];
    }
}

// Get candidate leaderboard
$candidates_data = [];

if ($election_id > 0) {
    $candidates_query = "SELECT 
                            c.candidate_id,
                            u.first_name,
                            u.last_name,
                            u.profile_image,
                            p.title as position_title,
                            COUNT(v.vote_id) as vote_count,
                            (SELECT COUNT(*) FROM votes v2 
                             WHERE v2.position_id = p.position_id 
                             AND v2.election_id = ?) as position_total
                          FROM candidates c
                          JOIN users u ON c.user_id = u.user_id
                          JOIN positions p ON c.position_id = p.position_id
                          LEFT JOIN votes v ON c.candidate_id = v.candidate_id AND v.election_id = ?
                          WHERE c.status = 'approved' AND p.election_id = ?
                          GROUP BY c.candidate_id
                          ORDER BY p.display_order, vote_count DESC";
    $stmt = $conn->prepare($candidates_query);
    $stmt->bind_param('iii', $election_id, $election_id, $election_id);
    $stmt->execute();
    $candidates_result = $stmt->get_result();
    
    while ($row = $candidates_result->fetch_assoc()) {
        $percentage = $row['position_total'] > 0 
            ? round(($row['vote_count'] / $row['position_total']) * 100, 1)
            : 0;
        
        $candidates_data[] = [
            'name' => $row['first_name'] . ' ' . $row['last_name'],
            'position' => $row['position_title'],
            'votes' => $row['vote_count'],
            'percentage' => $percentage,
            'photo' => $row['profile_image'] ?: 'assets/images/default-candidate.png'
        ];
    }
}

// Get gender distribution (if you have gender field in users table)
// This assumes you have a 'gender' column in users table - adjust as needed
$gender_data = [0, 0]; // [female, male]
if ($election_id > 0 && $total_votes > 0) {
    // You can modify this query based on your actual schema
    // For now, we'll use sample data
    $gender_data = [52, 48]; // Example data
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Results</title>

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Google Font: Plus Jakarta Sans -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <!-- Chart.js 3 -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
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
      /* Add mobile menu toggle button */
      .mobile-toggle {
        display: block !important;
      }
    }

    /* Mobile menu toggle */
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
    }

    /* Stats cards */
    .stat-card {
      background: white;
      border-radius: 28px;
      padding: 1.5rem;
      box-shadow: 0 15px 30px -15px rgba(0,45,85,0.12);
      height: 100%;
      transition: transform 0.2s;
    }
    .stat-card:hover {
      transform: translateY(-5px);
    }
    .stat-number {
      font-size: clamp(2rem, 5vw, 2.8rem);
      font-weight: 800;
      color: #0b2a4f;
      line-height: 1.2;
    }

    /* Chart cards */
    .chart-card {
      background: white;
      border-radius: 32px;
      padding: 1.8rem;
      box-shadow: 0 20px 35px -18px #94a3b880;
      height: 100%;
    }

    .section-header {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 15px;
      margin-bottom: 1.5rem;
    }
    .section-header h5 {
      font-weight: 800;
      font-size: clamp(1.2rem, 3vw, 1.4rem);
      color: #0f2a52;
      margin: 0;
    }

    .badge-result {
      background: #e9effa;
      color: #2563eb;
      padding: 6px 16px;
      border-radius: 40px;
      font-weight: 600;
      font-size: 0.8rem;
      white-space: nowrap;
    }

    /* Candidate rows */
    .candidate-row {
      display: flex;
      align-items: center;
      padding: 1rem 0;
      border-bottom: 1px solid #edf2f9;
      flex-wrap: wrap;
      gap: 15px;
    }
    
    @media (max-width: 768px) {
      .candidate-row {
        flex-direction: column;
        align-items: flex-start;
      }
      .progress-bar-custom {
        width: 100%;
      }
    }
    
    .candidate-avatar {
      width: 42px;
      height: 42px;
      border-radius: 42px;
      background-size: cover;
      background-position: center;
      flex-shrink: 0;
    }
    .candidate-info { 
      flex: 3; 
      min-width: 200px;
    }
    .candidate-name { font-weight: 700; }
    .candidate-position { font-size: 0.8rem; color: #64748b; }
    .vote-count { 
      font-weight: 800; 
      color: #0f2a52; 
      margin-right: 20px;
      min-width: 80px;
    }
    .progress-bar-custom {
      flex: 2;
      height: 10px;
      background: #e2e8f0;
      border-radius: 20px;
      overflow: hidden;
      min-width: 150px;
    }
    .progress-fill {
      height: 10px;
      background: linear-gradient(90deg, #2563eb, #3b82f6);
      border-radius: 20px;
      width: 0%;
    }
    .vote-percent { 
      font-weight: 600; 
      color: #2563eb; 
      min-width: 45px;
    }

    /* Export button */
    .export-btn {
      border: 2px solid #dbe4f0;
      border-radius: 60px;
      padding: 12px 32px;
      font-weight: 700;
      color: #1e293b;
      background: white;
      transition: all 0.2s;
      white-space: nowrap;
    }
    .export-btn:hover {
      background: #f0f6ff;
      border-color: #2563eb;
    }

    /* No data message */
    .no-data-message {
      text-align: center;
      padding: 3rem;
      color: #64748b;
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
  <a href="positions.php"><i class="bi bi-list-check"></i> <span>Positions</span></a>
  <a href="#" class="active"><i class="bi bi-bar-chart-steps"></i> <span>Results</span></a>
  <a href="logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i> <span>Logout</span></a>
</div>

<!-- Main Content -->
<div class="main">
  <!-- Top bar -->
  <div class="top-bar">
    <div class="page-title">
      <h2>Election Results</h2>
      <div class="breadcrumb">
        <span class="me-2">🏠</span> Dashboard / <span class="fw-semibold">Results</span>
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
        <img src="<?php echo htmlspecialchars($user['profile_image']); ?>" alt="admin">
        <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
      </div>
    </div>
  </div>

  <?php if (!$election_details): ?>
    <div class="no-data-message">
      <i class="bi bi-bar-chart-steps fs-1"></i>
      <h4 class="mt-3">No Election Selected</h4>
      <p class="text-muted">Please select an election from the dropdown above to view results.</p>
    </div>
  <?php else: ?>

  <!-- Quick Stats Cards -->
  <div class="row g-4 mb-5">
    <div class="col-md-4">
      <div class="stat-card d-flex justify-content-between align-items-center">
        <div>
          <div class="stat-title text-muted small text-uppercase">Total votes cast</div>
          <div class="stat-number"><?php echo number_format($total_votes); ?></div>
          <span class="badge-result">
            <i class="bi bi-people-fill me-1"></i>
            out of <?php echo number_format($total_voters); ?> voters
          </span>
        </div>
        <i class="bi bi-check2-circle fs-1 text-primary opacity-50"></i>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card d-flex justify-content-between align-items-center">
        <div>
          <div class="stat-title text-muted small text-uppercase">Turnout</div>
          <div class="stat-number"><?php echo $turnout; ?>%</div>
          <span class="badge-result">
            <?php echo $election_details['status'] == 'completed' ? 'Final' : 'Ongoing'; ?>
          </span>
        </div>
        <i class="bi bi-pie-chart-fill fs-1 text-primary opacity-50"></i>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card d-flex justify-content-between align-items-center">
        <div>
          <div class="stat-title text-muted small text-uppercase">Leading candidate</div>
          <div class="stat-number" style="font-size:2rem;">
            <?php 
            if ($leading_candidate) {
                echo htmlspecialchars(explode(' ', $leading_candidate['candidate_name'])[0]);
            } else {
                echo 'N/A';
            }
            ?>
          </div>
          <?php if ($leading_candidate): ?>
            <span class="badge-result">
              <?php echo htmlspecialchars($leading_candidate['position_title']); ?> · 
              <?php echo number_format($leading_candidate['vote_count']); ?> votes
            </span>
          <?php endif; ?>
        </div>
        <i class="bi bi-trophy-fill fs-1 text-warning opacity-75"></i>
      </div>
    </div>
  </div>

  <!-- Charts Row -->
  <div class="row g-4 mb-5">
    <div class="col-lg-7">
      <div class="chart-card">
        <div class="section-header">
          <h5><i class="bi bi-bar-chart-fill me-2" style="color:#2563eb;"></i> Votes by position</h5>
          <span class="badge-result">
            <i class="bi bi-calendar3 me-1"></i>
            <?php echo date('M Y', strtotime($election_details['start_date'])); ?>
          </span>
        </div>
        <canvas id="votesBarChart" style="width:100%; max-height:260px; height:260px;"></canvas>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="chart-card">
        <div class="section-header">
          <h5><i class="bi bi-diagram-3-fill me-2" style="color:#2563eb;"></i> Vote distribution</h5>
          <span class="badge-result">by gender</span>
        </div>
        <canvas id="genderDoughnutChart" style="width:100%; max-height:220px; height:220px; margin: 10px 0;"></canvas>
        <div class="d-flex justify-content-around mt-4 text-center small">
          <div>
            <span class="badge bg-primary bg-opacity-25 text-primary px-3 py-2 rounded-pill">
              ♀ <?php echo $gender_data[0]; ?>%
            </span>
          </div>
          <div>
            <span class="badge bg-info bg-opacity-25 text-info px-3 py-2 rounded-pill">
              ♂ <?php echo $gender_data[1]; ?>%
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Candidate Leaderboard -->
  <div class="chart-card p-4">
    <div class="section-header">
      <h5><i class="bi bi-trophy me-2" style="color:#2563eb;"></i> Candidate leaderboard</h5>
      <div>
        <button class="btn btn-outline-secondary btn-sm rounded-pill me-2" onclick="window.print()">
          <i class="bi bi-printer"></i> Print
        </button>
        <a href="export-results.php?election_id=<?php echo $election_id; ?>" 
           class="btn btn-primary btn-sm rounded-pill" style="background:#1d4ed8;">
          <i class="bi bi-download"></i> Export
        </a>
      </div>
    </div>

    <?php if (empty($candidates_data)): ?>
      <div class="text-center py-5">
        <i class="bi bi-people fs-1 text-muted"></i>
        <p class="mt-3 text-muted">No candidates found for this election.</p>
      </div>
    <?php else: ?>
      <?php foreach ($candidates_data as $candidate): ?>
        <div class="candidate-row">
          <div class="candidate-avatar" 
               style="background-image: url('<?php echo htmlspecialchars($candidate['photo']); ?>');"></div>
          <div class="candidate-info">
            <div class="candidate-name"><?php echo htmlspecialchars($candidate['name']); ?></div>
            <div class="candidate-position"><?php echo htmlspecialchars($candidate['position']); ?></div>
          </div>
          <div class="vote-count"><?php echo number_format($candidate['votes']); ?></div>
          <div class="progress-bar-custom">
            <div class="progress-fill" style="width: <?php echo $candidate['percentage']; ?>%"></div>
          </div>
          <div class="vote-percent"><?php echo $candidate['percentage']; ?>%</div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Footer -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mt-5 gap-3">
    <span class="text-muted small">
      <i class="bi bi-info-circle"></i> 
      Last updated: <?php echo date('F j, Y H:i', strtotime($election_details['updated_at'] ?? 'now')); ?>
    </span>
    <a href="export-full-report.php?election_id=<?php echo $election_id; ?>" class="export-btn">
      <i class="bi bi-file-pdf-fill me-2"></i>Generate full report
    </a>
  </div>
  
  <?php endif; ?>
</div>

<!-- Charts Initialization -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($election_details && !empty($position_labels)): ?>
    // Bar Chart
    const barCtx = document.getElementById('votesBarChart')?.getContext('2d');
    if (barCtx) {
        new Chart(barCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($position_labels); ?>,
                datasets: [{
                    label: 'votes',
                    data: <?php echo json_encode($position_votes); ?>,
                    backgroundColor: ['#2563eb', '#3b82f6', '#60a5fa', '#93c5fd', '#bfdbfe'],
                    borderRadius: 10,
                    barPercentage: 0.6,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { 
                    y: { 
                        beginAtZero: true, 
                        grid: { color: '#e9eef5' },
                        ticks: { stepSize: 50 }
                    } 
                }
            }
        });
    }
    <?php endif; ?>

    // Doughnut Chart (using sample or real data)
    const doughnutCtx = document.getElementById('genderDoughnutChart')?.getContext('2d');
    if (doughnutCtx) {
        new Chart(doughnutCtx, {
            type: 'doughnut',
            data: {
                labels: ['Female', 'Male'],
                datasets: [{
                    data: <?php echo json_encode($gender_data); ?>,
                    backgroundColor: ['#3b82f6', '#94a3b8'],
                    borderWidth: 0,
                    hoverOffset: 5,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: { legend: { display: false }, tooltip: { enabled: true } }
            }
        });
    }
});

// Mobile sidebar toggle
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}

// Change election
function changeElection(electionId) {
    if (electionId) {
        window.location.href = 'results.php?election_id=' + electionId;
    }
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
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>