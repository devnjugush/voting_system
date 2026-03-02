<?php
// already-voted.php - Page shown when user has already voted
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = new Database();
$conn = $db->getConnection();

// Get user information
$user_id = $_SESSION['user_id'];
$user_query = "SELECT first_name, last_name, email, profile_image FROM users WHERE user_id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get voting history
$history_query = "SELECT 
    e.title as election_title,
    e.start_date,
    e.end_date,
    v.voted_at,
    COUNT(DISTINCT v2.vote_id) as total_votes_cast
FROM voters v
JOIN elections e ON v.election_id = e.election_id
LEFT JOIN votes v2 ON v.voter_id = v2.voter_id
WHERE v.user_id = ? AND v.has_voted = 1
GROUP BY v.voter_id
ORDER BY v.voted_at DESC
LIMIT 5";
$stmt = $conn->prepare($history_query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$history = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Already Voted</title>

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Google Font: Plus Jakarta Sans -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }

    /* Main container */
    .voted-container {
      width: 100%;
      max-width: 700px;
      margin: 0 auto;
    }

    /* Card styling */
    .voted-card {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      border-radius: 40px;
      padding: 3rem;
      box-shadow: 0 35px 60px -25px rgba(0, 0, 0, 0.4);
      border: 1px solid rgba(255,255,255,0.3);
      text-align: center;
    }

    /* Success icon */
    .success-icon {
      width: 120px;
      height: 120px;
      background: linear-gradient(135deg, #10b981, #059669);
      border-radius: 60px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 2rem;
      box-shadow: 0 20px 30px -10px rgba(16, 185, 129, 0.4);
    }

    .success-icon i {
      font-size: 4rem;
      color: white;
    }

    /* Thank you message */
    .thank-you h1 {
      font-size: 2.5rem;
      font-weight: 800;
      background: linear-gradient(135deg, #1f2937, #374151);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      margin-bottom: 1rem;
    }

    .thank-you .subtitle {
      font-size: 1.2rem;
      color: #6b7280;
      margin-bottom: 2rem;
    }

    /* User info */
    .user-info {
      background: #f3f4f6;
      border-radius: 60px;
      padding: 1.2rem 2rem;
      display: inline-flex;
      align-items: center;
      gap: 15px;
      margin-bottom: 2.5rem;
    }

    .user-info img {
      width: 50px;
      height: 50px;
      border-radius: 50px;
      object-fit: cover;
      border: 3px solid white;
    }

    .user-info .user-details {
      text-align: left;
    }

    .user-info .user-name {
      font-weight: 700;
      color: #1f2937;
    }

    .user-info .user-email {
      font-size: 0.9rem;
      color: #6b7280;
    }

    /* Stats cards */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 1rem;
      margin-bottom: 2.5rem;
    }

    .stat-item {
      background: white;
      border-radius: 30px;
      padding: 1.5rem 1rem;
      box-shadow: 0 10px 25px -12px rgba(0,0,0,0.1);
    }

    .stat-item .stat-value {
      font-size: 2rem;
      font-weight: 800;
      color: #059669;
      line-height: 1.2;
    }

    .stat-item .stat-label {
      color: #6b7280;
      font-size: 0.9rem;
      font-weight: 500;
    }

    /* Message box */
    .message-box {
      background: #e0f2fe;
      border-radius: 30px;
      padding: 1.5rem;
      margin-bottom: 2rem;
      display: flex;
      align-items: center;
      gap: 15px;
      text-align: left;
    }

    .message-box i {
      font-size: 2.5rem;
      color: #0369a1;
    }

    .message-box p {
      color: #0c4a6e;
      margin: 0;
      font-weight: 500;
    }

    /* Voting history */
    .history-section {
      background: #f9fafb;
      border-radius: 30px;
      padding: 1.8rem;
      margin-bottom: 2rem;
      text-align: left;
    }

    .history-section h3 {
      font-weight: 700;
      color: #1f2937;
      margin-bottom: 1.2rem;
      font-size: 1.3rem;
    }

    .history-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 1rem 0;
      border-bottom: 1px solid #e5e7eb;
    }

    .history-item:last-child {
      border-bottom: none;
    }

    .history-item .election-title {
      font-weight: 600;
      color: #1f2937;
    }

    .history-item .vote-date {
      color: #6b7280;
      font-size: 0.9rem;
    }

    .history-item .vote-badge {
      background: #10b981;
      color: white;
      padding: 4px 12px;
      border-radius: 40px;
      font-size: 0.8rem;
      font-weight: 600;
    }

    /* Action buttons */
    .action-buttons {
      display: flex;
      gap: 1rem;
      justify-content: center;
      flex-wrap: wrap;
    }

    .btn-primary-custom {
      background: linear-gradient(135deg, #667eea, #764ba2);
      border: none;
      border-radius: 60px;
      padding: 14px 32px;
      font-weight: 600;
      color: white;
      text-decoration: none;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      box-shadow: 0 10px 20px -8px rgba(102, 126, 234, 0.6);
    }

    .btn-primary-custom:hover {
      transform: translateY(-2px);
      box-shadow: 0 15px 25px -8px rgba(102, 126, 234, 0.8);
      color: white;
    }

    .btn-secondary-custom {
      background: white;
      border: 2px solid #e5e7eb;
      border-radius: 60px;
      padding: 14px 32px;
      font-weight: 600;
      color: #4b5563;
      text-decoration: none;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 10px;
    }

    .btn-secondary-custom:hover {
      border-color: #667eea;
      color: #667eea;
      background: #f5f3ff;
    }

    /* Footer */
    .footer-note {
      margin-top: 2rem;
      color: #9ca3af;
      font-size: 0.9rem;
    }

    /* Responsive */
    @media (max-width: 640px) {
      .voted-card {
        padding: 2rem 1.5rem;
      }

      .stats-grid {
        grid-template-columns: 1fr;
        gap: 0.8rem;
      }

      .message-box {
        flex-direction: column;
        text-align: center;
      }

      .action-buttons {
        flex-direction: column;
      }

      .btn-primary-custom, .btn-secondary-custom {
        width: 100%;
        justify-content: center;
      }
    }

    /* Animation */
    @keyframes checkmark {
      0% { transform: scale(0); }
      50% { transform: scale(1.2); }
      100% { transform: scale(1); }
    }

    .success-icon {
      animation: checkmark 0.5s ease-in-out;
    }
  </style>
</head>
<body>

<div class="voted-container">
  <div class="voted-card">
    <!-- Success Icon -->
    <div class="success-icon">
      <i class="bi bi-check-circle-fill"></i>
    </div>

    <!-- Thank You Message -->
    <div class="thank-you">
      <h1>Thank You!</h1>
      <p class="subtitle">Your vote has been successfully recorded</p>
    </div>

    <!-- User Info -->
    <div class="user-info">
      <img src="<?php echo htmlspecialchars($user['profile_image'] ?? 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop'); ?>" alt="Profile">
      <div class="user-details">
        <div class="user-name"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
        <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
      </div>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-value">✓</div>
        <div class="stat-label">Vote Cast</div>
      </div>
      <div class="stat-item">
        <div class="stat-value">1</div>
        <div class="stat-label">Election</div>
      </div>
      <div class="stat-item">
        <div class="stat-value">🎉</div>
        <div class="stat-label">Completed</div>
      </div>
    </div>

    <!-- Message Box -->
    <div class="message-box">
      <i class="bi bi-shield-check"></i>
      <p>
        <strong>You've already cast your vote in this election.</strong><br>
        Each voter can only vote once per election. Thank you for participating in the democratic process!
      </p>
    </div>

    <!-- Voting History -->
    <?php if ($history && $history->num_rows > 0): ?>
    <div class="history-section">
      <h3><i class="bi bi-clock-history me-2"></i>Your Voting History</h3>
      <?php while ($vote = $history->fetch_assoc()): ?>
      <div class="history-item">
        <div>
          <div class="election-title"><?php echo htmlspecialchars($vote['election_title']); ?></div>
          <div class="vote-date"><?php echo date('F j, Y \a\t g:i A', strtotime($vote['voted_at'])); ?></div>
        </div>
        <span class="vote-badge">
          <i class="bi bi-check-circle-fill me-1"></i>Voted
        </span>
      </div>
      <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <!-- Action Buttons -->
    <div class="action-buttons">
      <a href="student-results.php" class="btn-primary-custom">
        <i class="bi bi-bar-chart-steps"></i>
        View Results
      </a>
      <a href="voter-dashboard.php" class="btn-secondary-custom">
        <i class="bi bi-house-door"></i>
        Go to Dashboard
      </a>
      <a href="logout.php" class="btn-secondary-custom">
        <i class="bi bi-box-arrow-right"></i>
        Logout
      </a>
    </div>

    <!-- Footer Note -->
    <div class="footer-note">
      <i class="bi bi-info-circle me-1"></i>
      Your vote is anonymous and secure. Thank you for making your voice heard!
    </div>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Confetti Effect (optional celebration) -->
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1"></script>
<script>
  // Trigger confetti on page load
  window.onload = function() {
    confetti({
      particleCount: 100,
      spread: 70,
      origin: { y: 0.6 }
    });
  };
</script>

</body>
</html>