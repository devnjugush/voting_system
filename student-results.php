<?php
// student-results.php - Public Results Page for Students
session_start();

// Check if user is logged in (optional - you can make this public or require login)
$is_logged_in = isset($_SESSION['user_id']);
$user = null;

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = new Database();
$conn = $db->getConnection();

// Get user info if logged in
if ($is_logged_in) {
    $user_id = $_SESSION['user_id'];
    $user_query = "SELECT first_name, last_name, profile_image FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($user_query);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
}

// Get selected election (default to most recent completed or active)
$election_id = isset($_GET['election_id']) ? (int)$_GET['election_id'] : 0;

// Get all elections for dropdown (only completed or active)
$elections_query = "SELECT election_id, title, status, start_date, end_date 
                   FROM elections 
                   WHERE status IN ('completed', 'active')
                   ORDER BY 
                       CASE status 
                           WHEN 'active' THEN 1 
                           WHEN 'completed' THEN 2 
                       END,
                       end_date DESC";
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

// Get election details
$election_details = null;
$total_votes = 0;
$total_voters = 0;
$turnout = 0;
$participating_candidates = 0;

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
    
    // Get total participating candidates
    $candidates_query = "SELECT COUNT(DISTINCT candidate_id) as total 
                        FROM votes WHERE election_id = ?";
    $stmt = $conn->prepare($candidates_query);
    $stmt->bind_param('i', $election_id);
    $stmt->execute();
    $participating_candidates = $stmt->get_result()->fetch_assoc()['total'];
}

// Get results by position with candidates
$results_data = [];

if ($election_id > 0) {
    $results_query = "SELECT 
        p.position_id,
        p.title as position_title,
        p.display_order,
        c.candidate_id,
        CONCAT(u.first_name, ' ', u.last_name) as candidate_name,
        u.profile_image,
        c.manifesto,
        COUNT(v.vote_id) as vote_count,
        (SELECT COUNT(*) FROM votes v2 
         JOIN candidates c2 ON v2.candidate_id = c2.candidate_id 
         WHERE c2.position_id = p.position_id AND v2.election_id = ?) as position_total
    FROM positions p
    LEFT JOIN candidates c ON p.position_id = c.position_id AND c.status = 'approved'
    LEFT JOIN users u ON c.user_id = u.user_id
    LEFT JOIN votes v ON c.candidate_id = v.candidate_id AND v.election_id = ?
    WHERE p.election_id = ?
    GROUP BY c.candidate_id, p.position_id
    ORDER BY p.display_order, vote_count DESC";
    
    $stmt = $conn->prepare($results_query);
    $stmt->bind_param('iii', $election_id, $election_id, $election_id);
    $stmt->execute();
    $results = $stmt->get_result();
    
    // Organize results by position
    while ($row = $results->fetch_assoc()) {
        $position_id = $row['position_id'];
        
        if (!isset($results_data[$position_id])) {
            $results_data[$position_id] = [
                'title' => $row['position_title'],
                'display_order' => $row['display_order'],
                'candidates' => []
            ];
        }
        
        if ($row['candidate_id']) {
            $percentage = $row['position_total'] > 0 
                ? round(($row['vote_count'] / $row['position_total']) * 100, 1)
                : 0;
            
            $results_data[$position_id]['candidates'][] = [
                'candidate_id' => $row['candidate_id'],
                'name' => $row['candidate_name'],
                'profile_image' => $row['profile_image'],
                'manifesto' => $row['manifesto'],
                'votes' => $row['vote_count'],
                'percentage' => $percentage
            ];
        }
    }
    
    // Sort positions by display order
    uasort($results_data, function($a, $b) {
        return $a['display_order'] - $b['display_order'];
    });
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Election Results</title>

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Google Font: Plus Jakarta Sans -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <!-- Chart.js for visualizations -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: #f0f4fb;
      color: #1e293b;
      min-height: 100vh;
    }

    /* Navigation for students */
    .student-nav {
      background: white;
      padding: 1rem 2rem;
      box-shadow: 0 2px 10px rgba(0,0,0,0.1);
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .logo-area {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .logo-icon {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      width: 40px;
      height: 40px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .logo-icon svg {
      width: 24px;
      height: 24px;
      fill: white;
    }

    .logo-text {
      font-size: 1.5rem;
      font-weight: 800;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    .nav-links {
      display: flex;
      gap: 1rem;
      align-items: center;
      flex-wrap: wrap;
    }

    .nav-link {
      color: #4b5563;
      text-decoration: none;
      font-weight: 600;
      padding: 0.5rem 1rem;
      border-radius: 40px;
      transition: all 0.3s;
    }

    .nav-link:hover {
      background: #f3f4f6;
      color: #667eea;
    }

    .nav-link.active {
      background: #667eea;
      color: white;
    }

    .user-profile {
      display: flex;
      align-items: center;
      gap: 10px;
      background: #f3f4f6;
      padding: 0.5rem 1rem 0.5rem 0.5rem;
      border-radius: 40px;
    }

    .user-profile img {
      width: 32px;
      height: 32px;
      border-radius: 32px;
      object-fit: cover;
    }

    .user-profile span {
      font-weight: 600;
      color: #1f2937;
    }

    /* Main container */
    .results-container {
      max-width: 1200px;
      margin: 2rem auto;
      padding: 0 1.5rem;
    }

    /* Header section */
    .results-header {
      background: white;
      border-radius: 30px;
      padding: 2rem;
      margin-bottom: 2rem;
      box-shadow: 0 10px 25px -12px rgba(0,0,0,0.1);
    }

    .results-header h1 {
      font-size: 2.2rem;
      font-weight: 800;
      color: #1f2937;
      margin-bottom: 0.5rem;
    }

    .results-header .election-meta {
      color: #6b7280;
      margin-bottom: 1.5rem;
    }

    /* Election selector */
    .election-selector {
      background: #f3f4f6;
      border-radius: 60px;
      padding: 0.5rem;
      display: inline-flex;
      flex-wrap: wrap;
      gap: 0.5rem;
    }

    .election-option {
      padding: 0.5rem 1.5rem;
      border-radius: 40px;
      text-decoration: none;
      color: #4b5563;
      font-weight: 600;
      transition: all 0.3s;
    }

    .election-option:hover {
      background: #e5e7eb;
    }

    .election-option.active {
      background: white;
      color: #667eea;
      box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    /* Stats cards */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin: 2rem 0;
    }

    .stat-card {
      background: white;
      border-radius: 24px;
      padding: 1.5rem;
      text-align: center;
      box-shadow: 0 4px 12px rgba(0,0,0,0.05);
      transition: transform 0.3s;
    }

    .stat-card:hover {
      transform: translateY(-5px);
    }

    .stat-icon {
      width: 50px;
      height: 50px;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      border-radius: 50px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 1rem;
    }

    .stat-icon i {
      font-size: 1.5rem;
      color: white;
    }

    .stat-value {
      font-size: 2rem;
      font-weight: 800;
      color: #1f2937;
      line-height: 1.2;
    }

    .stat-label {
      color: #6b7280;
      font-weight: 500;
    }

    /* Position cards */
    .position-card {
      background: white;
      border-radius: 30px;
      padding: 2rem;
      margin-bottom: 2rem;
      box-shadow: 0 10px 25px -12px rgba(0,0,0,0.1);
    }

    .position-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .position-header h2 {
      font-size: 1.8rem;
      font-weight: 700;
      color: #1f2937;
    }

    .position-stats {
      background: #f3f4f6;
      padding: 0.5rem 1rem;
      border-radius: 40px;
      font-weight: 600;
      color: #4b5563;
    }

    /* Candidate rows */
    .candidate-row {
      display: flex;
      align-items: center;
      padding: 1rem 0;
      border-bottom: 1px solid #e5e7eb;
      gap: 1.5rem;
      flex-wrap: wrap;
    }

    .candidate-row:last-child {
      border-bottom: none;
    }

    .candidate-rank {
      width: 30px;
      height: 30px;
      background: #f3f4f6;
      border-radius: 30px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      color: #4b5563;
    }

    .candidate-rank.winner {
      background: linear-gradient(135deg, #fbbf24, #f59e0b);
      color: white;
    }

    .candidate-photo {
      width: 60px;
      height: 60px;
      border-radius: 60px;
      object-fit: cover;
      border: 3px solid white;
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }

    .candidate-info {
      flex: 2;
      min-width: 200px;
    }

    .candidate-name {
      font-weight: 700;
      font-size: 1.2rem;
      color: #1f2937;
    }

    .candidate-manifesto {
      color: #6b7280;
      font-size: 0.9rem;
      margin-top: 0.2rem;
    }

    .candidate-votes {
      flex: 1;
      min-width: 150px;
    }

    .vote-bar-container {
      background: #e5e7eb;
      border-radius: 20px;
      height: 10px;
      width: 100%;
      margin-bottom: 0.3rem;
    }

    .vote-bar {
      height: 10px;
      background: linear-gradient(90deg, #667eea, #764ba2);
      border-radius: 20px;
      transition: width 0.3s;
    }

    .vote-numbers {
      display: flex;
      justify-content: space-between;
      font-size: 0.9rem;
    }

    .vote-count {
      font-weight: 700;
      color: #1f2937;
    }

    .vote-percentage {
      color: #667eea;
      font-weight: 600;
    }

    .winner-badge {
      background: linear-gradient(135deg, #fbbf24, #f59e0b);
      color: white;
      padding: 0.3rem 1rem;
      border-radius: 40px;
      font-size: 0.8rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    /* Chart container */
    .chart-container {
      background: white;
      border-radius: 30px;
      padding: 2rem;
      margin: 2rem 0;
      box-shadow: 0 10px 25px -12px rgba(0,0,0,0.1);
    }

    /* Footer */
    .results-footer {
      text-align: center;
      margin-top: 3rem;
      padding: 2rem;
      color: #6b7280;
      border-top: 1px solid #e5e7eb;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .student-nav {
        flex-direction: column;
        text-align: center;
      }

      .candidate-row {
        flex-direction: column;
        align-items: flex-start;
      }

      .candidate-rank {
        display: none;
      }

      .position-header {
        flex-direction: column;
        align-items: flex-start;
      }
    }

    /* Loading state */
    .loading {
      text-align: center;
      padding: 3rem;
      color: #6b7280;
    }

    .spinner {
      width: 40px;
      height: 40px;
      border: 3px solid #f3f4f6;
      border-top: 3px solid #667eea;
      border-radius: 50%;
      animation: spin 1s linear infinite;
      margin: 0 auto 1rem;
    }

    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }
  </style>
</head>
<body>

<!-- Navigation -->
<nav class="student-nav">
  <div class="logo-area">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24">
        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 4c1.1 0 2 .9 2 2s-.9 2-2 2-2-.9-2-2 .9-2 2-2zm0 13c-2.33 0-4.31-1.46-5.11-3.5h10.22c-.8 2.04-2.78 3.5-5.11 3.5z"/>
      </svg>
    </div>
    <span class="logo-text">VistaElect</span>
  </div>

  <div class="nav-links">
    <a href="voting.php" class="nav-link">Vote</a>
    <a href="student-results.php" class="nav-link active">Results</a>
    <?php if ($is_logged_in): ?>
    <div class="user-profile">
      <img src="<?php echo htmlspecialchars($user['profile_image'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop'); ?>" alt="Profile">
      <span><?php echo htmlspecialchars($user['first_name']); ?></span>
    </div>
    <a href="logout.php" class="nav-link">Logout</a>
    <?php else: ?>
    <a href="login.php" class="nav-link">Login</a>
    <a href="register.php" class="nav-link">Register</a>
    <?php endif; ?>
  </div>
</nav>

<!-- Main Content -->
<div class="results-container">
  <!-- Header -->
  <div class="results-header">
    <h1>📊 Election Results</h1>
    <p class="election-meta">View real-time results from current and past elections</p>

    <!-- Election Selector -->
    <?php if (!empty($elections)): ?>
    <div class="election-selector">
      <?php foreach ($elections as $election): ?>
      <a href="?election_id=<?php echo $election['election_id']; ?>" 
         class="election-option <?php echo $election_id == $election['election_id'] ? 'active' : ''; ?>">
        <?php echo htmlspecialchars($election['title']); ?>
        <?php if ($election['status'] === 'active'): ?>
          <span class="badge bg-success ms-2">Live</span>
        <?php endif; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$election_details): ?>
    <div class="text-center py-5">
      <i class="bi bi-bar-chart-steps fs-1 text-muted"></i>
      <h4 class="mt-3">No Elections Available</h4>
      <p class="text-muted">There are no elections with results to display at this time.</p>
    </div>
  <?php else: ?>

  <!-- Statistics Cards -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon">
        <i class="bi bi-people"></i>
      </div>
      <div class="stat-value"><?php echo number_format($total_voters); ?></div>
      <div class="stat-label">Registered Voters</div>
    </div>

    <div class="stat-card">
      <div class="stat-icon">
        <i class="bi bi-check2-circle"></i>
      </div>
      <div class="stat-value"><?php echo number_format($total_votes); ?></div>
      <div class="stat-label">Votes Cast</div>
    </div>

    <div class="stat-card">
      <div class="stat-icon">
        <i class="bi bi-pie-chart"></i>
      </div>
      <div class="stat-value"><?php echo $turnout; ?>%</div>
      <div class="stat-label">Voter Turnout</div>
    </div>

    <div class="stat-card">
      <div class="stat-icon">
        <i class="bi bi-person-badge"></i>
      </div>
      <div class="stat-value"><?php echo $participating_candidates; ?></div>
      <div class="stat-label">Candidates</div>
    </div>
  </div>

  <!-- Election Info -->
  <div class="chart-container">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
      <div>
        <h3 class="fw-bold mb-2"><?php echo htmlspecialchars($election_details['title']); ?></h3>
        <p class="text-muted mb-0"><?php echo htmlspecialchars($election_details['description']); ?></p>
      </div>
      <div class="text-end">
        <div class="mb-1">
          <i class="bi bi-calendar-event me-1"></i>
          <?php echo date('F j, Y', strtotime($election_details['start_date'])); ?> - 
          <?php echo date('F j, Y', strtotime($election_details['end_date'])); ?>
        </div>
        <span class="badge bg-<?php 
          echo $election_details['status'] === 'active' ? 'success' : 
              ($election_details['status'] === 'completed' ? 'secondary' : 'warning'); 
        ?> p-2">
          <?php echo ucfirst($election_details['status']); ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Results by Position -->
  <?php if (empty($results_data)): ?>
    <div class="chart-container text-center py-5">
      <i class="bi bi-inbox fs-1 text-muted"></i>
      <h4 class="mt-3">No Results Available</h4>
      <p class="text-muted">There are no results to display for this election yet.</p>
    </div>
  <?php else: ?>
    <?php foreach ($results_data as $position): ?>
    <div class="position-card">
      <div class="position-header">
        <h2><?php echo htmlspecialchars($position['title']); ?></h2>
        <span class="position-stats">
          <i class="bi bi-person-badge me-1"></i>
          <?php echo count($position['candidates']); ?> Candidates
        </span>
      </div>

      <?php 
      $winner_votes = !empty($position['candidates']) ? $position['candidates'][0]['votes'] : 0;
      foreach ($position['candidates'] as $index => $candidate): 
      $is_winner = $index === 0 && $candidate['votes'] > 0;
      ?>
      <div class="candidate-row">
        <div class="candidate-rank <?php echo $is_winner ? 'winner' : ''; ?>">
          <?php echo $index + 1; ?>
        </div>
        
        <img src="<?php echo htmlspecialchars($candidate['profile_image'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop'); ?>" 
             class="candidate-photo" alt="<?php echo htmlspecialchars($candidate['name']); ?>">
        
        <div class="candidate-info">
          <div class="candidate-name">
            <?php echo htmlspecialchars($candidate['name']); ?>
            <?php if ($is_winner): ?>
              <span class="winner-badge ms-2">
                <i class="bi bi-trophy-fill"></i> Winner
              </span>
            <?php endif; ?>
          </div>
          <?php if (!empty($candidate['manifesto'])): ?>
          <div class="candidate-manifesto">
            "<?php echo htmlspecialchars(substr($candidate['manifesto'], 0, 100)) . (strlen($candidate['manifesto']) > 100 ? '...' : ''); ?>"
          </div>
          <?php endif; ?>
        </div>

        <div class="candidate-votes">
          <div class="vote-bar-container">
            <div class="vote-bar" style="width: <?php echo $candidate['percentage']; ?>%"></div>
          </div>
          <div class="vote-numbers">
            <span class="vote-count"><?php echo number_format($candidate['votes']); ?> votes</span>
            <span class="vote-percentage"><?php echo $candidate['percentage']; ?>%</span>
          </div>
        </div>
      </div>
      <?php endforeach; ?>

      <?php if (empty($position['candidates'])): ?>
      <div class="text-center py-4 text-muted">
        <i class="bi bi-person-x fs-4"></i>
        <p class="mt-2">No candidates for this position</p>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <!-- Footer Note -->
  <div class="results-footer">
    <i class="bi bi-shield-check me-2"></i>
    Results are updated in real-time. Votes are anonymous and securely counted.
    <div class="mt-2">
      <a href="already-voted.php" class="text-decoration-none me-3">
        <i class="bi bi-arrow-left"></i> Back to Voting
      </a>
      <a href="#" onclick="window.print()" class="text-decoration-none">
        <i class="bi bi-printer"></i> Print Results
      </a>
    </div>
  </div>

  <?php endif; ?>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Add smooth scrolling for anchor links
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        e.preventDefault();
        document.querySelector(this.getAttribute('href')).scrollIntoView({
            behavior: 'smooth'
        });
    });
});

// Optional: Add animation when results load
document.addEventListener('DOMContentLoaded', function() {
    const voteBars = document.querySelectorAll('.vote-bar');
    voteBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0';
        setTimeout(() => {
            bar.style.width = width;
        }, 100);
    });
});
</script>

</body>
</html>