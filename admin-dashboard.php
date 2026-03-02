<?php
// admin-dashboard.php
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

// Get dashboard statistics
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM users WHERE role = 'student') as total_voters,
    (SELECT COUNT(*) FROM votes) as total_votes,
    (SELECT COUNT(*) FROM elections WHERE status = 'active') as active_elections,
    (SELECT COUNT(*) FROM candidates WHERE status = 'approved') as total_candidates,
    (SELECT COUNT(*) FROM positions WHERE status = 'open') as open_positions,
    (SELECT COUNT(*) FROM elections) as total_elections";

$stats = $conn->query($stats_query)->fetch_assoc();

// Calculate turnout percentage
$turnout = ($stats['total_voters'] > 0) 
    ? round(($stats['total_votes'] / $stats['total_voters']) * 100, 1) 
    : 0;

// Get recent positions with candidate counts
$positions_query = "SELECT 
    p.position_id,
    p.title,
    p.status,
    COUNT(DISTINCT c.candidate_id) as candidate_count
FROM positions p
LEFT JOIN candidates c ON p.position_id = c.position_id AND c.status = 'approved'
WHERE p.election_id = (SELECT election_id FROM elections WHERE status = 'active' LIMIT 1)
GROUP BY p.position_id
ORDER BY p.display_order
LIMIT 5";
$positions = $conn->query($positions_query);

// Get recent candidates
$candidates_query = "SELECT 
    c.candidate_id,
    u.first_name,
    u.last_name,
    u.profile_image,
    p.title as position_title,
    COUNT(v.vote_id) as vote_count
FROM candidates c
JOIN users u ON c.user_id = u.user_id
JOIN positions p ON c.position_id = p.position_id
LEFT JOIN votes v ON c.candidate_id = v.candidate_id
WHERE c.status = 'approved'
GROUP BY c.candidate_id
ORDER BY c.created_at DESC
LIMIT 5";
$candidates = $conn->query($candidates_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Admin Dashboard</title>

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
      box-shadow: 0 10px 18px -8px #1e3a8a66;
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
    }

    .sidebar a i { font-size: 1.4rem; width: 28px; color: #94a3b8; }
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
    }

    /* Top bar */
    .top-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
    }
    .page-title h2 {
      font-weight: 800;
      color: #0f2a52;
      margin: 0;
      font-size: 2rem;
    }

    .profile-pulse {
      display: flex;
      align-items: center;
      gap: 20px;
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

    /* Stat cards */
    .stat-card {
      background: white;
      border-radius: 28px;
      padding: 1.5rem;
      box-shadow: 0 15px 30px -15px rgba(0,45,85,0.12);
      transition: all 0.2s;
      height: 100%;
    }
    .stat-card:hover { transform: translateY(-3px); }
    .stat-number {
      font-size: 2.8rem;
      font-weight: 800;
      color: #0b2a4f;
      line-height: 1.2;
      margin: 8px 0 4px;
    }

    /* Table card */
    .table-card {
      background: white;
      border-radius: 28px;
      padding: 1.8rem;
      box-shadow: 0 15px 30px -15px #b0c6da60;
      margin-bottom: 2rem;
    }

    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }
    .section-header h5 {
      font-weight: 800;
      font-size: 1.4rem;
      color: #0f2a52;
      margin: 0;
    }

    .badge-modern {
      padding: 6px 14px;
      border-radius: 40px;
      font-weight: 600;
      font-size: 0.8rem;
    }
    .badge-active-modern {
      background: #dcfce7;
      color: #166534;
    }

    /* Responsive */
    @media (max-width: 1000px) {
      .sidebar { width: 90px; }
      .sidebar .logo-text, .sidebar a span { display: none; }
      .main { margin-left: 90px; }
    }
  </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
  <div class="logo-area">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 4c1.1 0 2 .9 2 2s-.9 2-2 2-2-.9-2-2 .9-2 2-2zm0 13c-2.33 0-4.31-1.46-5.11-3.5h10.22c-.8 2.04-2.78 3.5-5.11 3.5z"/></svg>
    </div>
    <div class="logo-text">VistaElect<span>admin</span></div>
  </div>
  <a href="admin-dashboard.php" class="active"><i class="bi bi-speedometer2"></i> <span>Dashboard</span></a>
  <a href="candidates.php"><i class="bi bi-people-fill"></i> <span>Candidates</span></a>
  <a href="positions.php"><i class="bi bi-list-check"></i> <span>Positions</span></a>
  <a href="results.php"><i class="bi bi-bar-chart-steps"></i> <span>Results</span></a>
  <a href="logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i> <span>Logout</span></a>
</div>

<!-- Main Content -->
<div class="main">
  <!-- Top Bar -->
  <div class="top-bar">
    <div class="page-title">
      <h2>Election Management</h2>
      <div class="breadcrumb">Dashboard / Overview</div>
    </div>
    <div class="profile-pulse">
      <div class="notification-badge"><i class="bi bi-bell-fill"></i></div>
      <div class="avatar">
        <img src="<?php echo htmlspecialchars($user['profile_image'] ?? 'https://images.unsplash.com/photo-1573497019940-1c28c88b4f3e?w=80&h=80&fit=crop'); ?>" alt="admin">
        <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
      </div>
    </div>
  </div>

  <!-- Overview Cards -->
  <div class="row g-4 mb-5">
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-title">📋 Total Voters</div>
        <div class="stat-number"><?php echo number_format($stats['total_voters'] ?? 0); ?></div>
        <div class="stat-footer text-primary">Registered students</div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-title">🗳️ Votes Cast</div>
        <div class="stat-number"><?php echo number_format($stats['total_votes'] ?? 0); ?></div>
        <div class="stat-footer text-primary"><?php echo $turnout; ?>% turnout</div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-title">📊 Active Elections</div>
        <div class="stat-number"><?php echo $stats['active_elections'] ?? 0; ?></div>
        <div class="stat-footer text-primary">Currently running</div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-title">⚡ Candidates</div>
        <div class="stat-number"><?php echo number_format($stats['total_candidates'] ?? 0); ?></div>
        <div class="stat-footer text-primary">Across <?php echo $stats['open_positions'] ?? 0; ?> positions</div>
      </div>
    </div>
  </div>

  <!-- Create Election Button -->
  <div class="d-flex justify-content-end mb-4">
    <button class="btn btn-primary rounded-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#createElectionModal">
      <i class="bi bi-plus-circle-fill me-2"></i>Create New Election
    </button>
  </div>

  <!-- Positions Table -->
  <div class="table-card">
    <div class="section-header">
      <h5><i class="bi bi-grid-3x3-gap-fill me-2" style="color:#2563eb;"></i> Recent Positions</h5>
      <a href="positions.php" class="btn btn-outline-primary-custom">View All</a>
    </div>
    <table class="table">
      <thead>
        <tr><th>Position</th><th>Candidates</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($positions && $positions->num_rows > 0): ?>
          <?php while($pos = $positions->fetch_assoc()): ?>
            <tr>
              <td class="fw-semibold"><?php echo htmlspecialchars($pos['title']); ?></td>
              <td><?php echo $pos['candidate_count']; ?></td>
              <td>
                <span class="badge-modern <?php echo $pos['status'] == 'open' ? 'badge-active-modern' : ''; ?>">
                  <?php echo ucfirst($pos['status']); ?>
                </span>
              </td>
              <td>
                <a href="positions.php?edit=<?php echo $pos['position_id']; ?>" class="btn btn-outline-secondary btn-sm">Manage</a>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="4" class="text-center text-muted">No positions found</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Candidates Table -->
  <div class="table-card">
    <div class="section-header">
      <h5><i class="bi bi-person-badge-fill me-2" style="color:#2563eb;"></i> Recent Candidates</h5>
      <a href="candidates.php" class="btn btn-outline-primary-custom">View All</a>
    </div>
    <table class="table">
      <thead>
        <tr><th>Name</th><th>Position</th><th>Votes</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($candidates && $candidates->num_rows > 0): ?>
          <?php while($cand = $candidates->fetch_assoc()): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img src="<?php echo htmlspecialchars($cand['profile_image'] ?? 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=40&h=40&fit=crop'); ?>" 
                       class="rounded-circle" width="34" height="34">
                  <?php echo htmlspecialchars($cand['first_name'] . ' ' . $cand['last_name']); ?>
                </div>
              </td>
              <td><?php echo htmlspecialchars($cand['position_title']); ?></td>
              <td><span class="fw-bold"><?php echo number_format($cand['vote_count']); ?></span></td>
              <td>
                <a href="candidates.php?edit=<?php echo $cand['candidate_id']; ?>" class="btn btn-outline-warning btn-sm">Edit</a>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="4" class="text-center text-muted">No candidates found</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Results Button -->
  <div class="d-flex justify-content-end">
    <a href="results.php" class="btn btn-outline-primary rounded-pill px-5 py-2 fw-semibold">
      <i class="bi bi-bar-chart-line-fill me-2"></i>View Detailed Results
    </a>
  </div>
</div>

<!-- Create Election Modal -->
<div class="modal fade" id="createElectionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="fw-bold">Create New Election</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="create-election.php">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Election Title</label>
            <input type="text" name="title" class="form-control" required>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Start Date</label>
              <input type="datetime-local" name="start_date" class="form-control" required>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">End Date</label>
              <input type="datetime-local" name="end_date" class="form-control" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="create_election" class="btn btn-primary">Create Election</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>