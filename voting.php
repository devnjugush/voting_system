<?php
// voting.php - Student Voting Page
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in and is a student
if (!isLoggedIn() || !isStudent()) {
    header('Location: login.php');
    exit();
}

$db = new Database();
$conn = $db->getConnection();

// Get current user info
$user_id = $_SESSION['user_id'];
$user_query = "SELECT first_name, last_name, profile_image FROM users WHERE user_id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get active election
$election_query = "SELECT * FROM elections WHERE status = 'active' AND NOW() BETWEEN start_date AND end_date LIMIT 1";
$election_result = $conn->query($election_query);
$election = $election_result->fetch_assoc();

// If no active election, show message
if (!$election) {
    header('Location: no-election.php');
    exit();
}

// Check if user has already voted
$voter_check = "SELECT voter_id, has_voted FROM voters 
                WHERE election_id = ? AND user_id = ?";
$stmt = $conn->prepare($voter_check);
$stmt->bind_param('ii', $election['election_id'], $user_id);
$stmt->execute();
$voter = $stmt->get_result()->fetch_assoc();

// If user hasn't been added as voter yet, add them
if (!$voter) {
    $insert_voter = "INSERT INTO voters (election_id, user_id, has_voted) VALUES (?, ?, FALSE)";
    $stmt = $conn->prepare($insert_voter);
    $stmt->bind_param('ii', $election['election_id'], $user_id);
    $stmt->execute();
    $voter_id = $conn->insert_id;
} else {
    $voter_id = $voter['voter_id'];
    // If already voted, redirect to thank you page
    if ($voter['has_voted']) {
        header('Location: already-voted.php');
        exit();
    }
}

// Calculate time remaining
$end_time = strtotime($election['end_date']);
$now = time();
$time_remaining = $end_time - $now;
$hours_remaining = floor($time_remaining / 3600);
$minutes_remaining = floor(($time_remaining % 3600) / 60);

// Get all positions with candidates for this election
$positions_query = "SELECT 
    p.position_id,
    p.title AS position_title,
    p.description,
    p.max_candidates,
    c.candidate_id,
    c.manifesto,
    c.photo_url,
    u.user_id,
    u.first_name,
    u.last_name,
    u.email
FROM positions p
LEFT JOIN candidates c ON p.position_id = c.position_id AND c.status = 'approved'
LEFT JOIN users u ON c.user_id = u.user_id
WHERE p.election_id = ? AND p.status = 'open'
ORDER BY p.display_order, c.candidate_id";

$stmt = $conn->prepare($positions_query);
$stmt->bind_param('i', $election['election_id']);
$stmt->execute();
$positions_result = $stmt->get_result();

// Organize data by position
$positions = [];
while ($row = $positions_result->fetch_assoc()) {
    $position_id = $row['position_id'];
    
    if (!isset($positions[$position_id])) {
        $positions[$position_id] = [
            'title' => $row['position_title'],
            'description' => $row['description'],
            'max_candidates' => $row['max_candidates'],
            'candidates' => []
        ];
    }
    
    if ($row['candidate_id']) {
        $positions[$position_id]['candidates'][] = [
            'candidate_id' => $row['candidate_id'],
            'user_id' => $row['user_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'manifesto' => $row['manifesto'],
            'photo_url' => $row['photo_url'] ?: 'assets/images/default-candidate.png'
        ];
    }
}

// Handle vote submission via AJAX or form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_vote'])) {
    // Process votes
    $votes = $_POST['votes'] ?? [];
    $success = true;
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        foreach ($votes as $position_id => $candidate_id) {
            // Insert vote
            $vote_query = "INSERT INTO votes (election_id, position_id, candidate_id, voter_id) 
                          VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($vote_query);
            $stmt->bind_param('iiii', 
                $election['election_id'],
                $position_id,
                $candidate_id,
                $voter_id
            );
            $stmt->execute();
        }
        
        // Update voter status
        $update_voter = "UPDATE voters SET has_voted = TRUE, voted_at = NOW() 
                        WHERE voter_id = ?";
        $stmt = $conn->prepare($update_voter);
        $stmt->bind_param('i', $voter_id);
        $stmt->execute();
        
        // Log the vote
        logAction($conn, $user_id, 'vote_cast', 
            "Voted in election: {$election['title']}");
        
        $conn->commit();
        
        // Return success response for AJAX
        if (isset($_POST['ajax'])) {
            echo json_encode(['success' => true]);
            exit();
        } else {
            header('Location: vote-confirmation.php');
            exit();
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error casting vote. Please try again.";
    }
}

// Get total positions count
$total_positions = count($positions);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Student Voting</title>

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
      background: #f4f8ff;
      color: #1e293b;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }

    /* Student header */
    .student-nav {
      background: white;
      padding: 0.8rem 2rem;
      box-shadow: 0 6px 18px rgba(0, 30, 60, 0.05);
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-bottom: 2px solid #eef3ff;
    }

    .logo-area-small {
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .logo-icon-small {
      background: #3b82f6;
      width: 40px;
      height: 40px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .logo-icon-small svg {
      width: 24px;
      height: 24px;
      fill: white;
    }
    .logo-text-small {
      font-weight: 800;
      font-size: 1.3rem;
      color: #0f2a52;
    }
    .logo-text-small span {
      font-weight: 400;
      font-size: 0.7rem;
      color: #5f6c84;
      display: block;
      line-height: 1.2;
    }

    .student-profile {
      display: flex;
      align-items: center;
      gap: 20px;
    }
    .student-avatar {
      display: flex;
      align-items: center;
      gap: 12px;
      background: #f8fcff;
      padding: 6px 16px 6px 10px;
      border-radius: 40px;
      border: 1px solid #dde7f5;
    }
    .student-avatar img {
      width: 38px;
      height: 38px;
      border-radius: 38px;
      object-fit: cover;
      border: 2px solid white;
    }
    .student-avatar span {
      font-weight: 600;
      color: #1e293b;
    }
    .logout-badge {
      background: none;
      border: 2px solid #e2e8f0;
      border-radius: 30px;
      padding: 8px 20px;
      font-weight: 600;
      color: #475569;
      transition: 0.1s;
      text-decoration: none;
    }
    .logout-badge:hover {
      background: #fee2e2;
      border-color: #f87171;
      color: #b91c1c;
    }

    /* Main container - FULLY RESPONSIVE */
    .voting-container {
      max-width: 1200px;
      margin: 2.5rem auto;
      padding: 0 1.5rem;
      width: 100%;
    }

    /* Election header */
    .election-header {
      background: white;
      border-radius: 38px;
      padding: 2rem 2.5rem;
      margin-bottom: 2.5rem;
      box-shadow: 0 18px 35px -16px #acc0db;
      border: 1px solid #ffffff;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
    }
    .election-header h2 {
      font-weight: 800;
      color: #0f2a52;
      font-size: clamp(1.5rem, 4vw, 2rem);
      margin: 0;
    }
    .election-header .badge-time {
      background: #e9effa;
      padding: 12px 28px;
      border-radius: 60px;
      font-weight: 700;
      color: #1e3a8a;
      font-size: 1.1rem;
      white-space: nowrap;
    }
    .election-header .badge-time i {
      margin-right: 8px;
      color: #2563eb;
    }

    /* Instructions card */
    .instructions-card {
      background: #e3efff;
      border-radius: 28px;
      padding: 1.2rem 2rem;
      margin-bottom: 2.5rem;
      display: flex;
      align-items: center;
      gap: 18px;
      border: 1px solid #b9d3fa;
      color: #0f2a52;
      font-weight: 500;
      flex-wrap: wrap;
    }
    .instructions-card i {
      font-size: 2rem;
      color: #2563eb;
    }

    /* Position cards */
    .position-card {
      background: white;
      border-radius: 38px;
      padding: clamp(1.5rem, 3vw, 2rem);
      margin-bottom: 2rem;
      box-shadow: 0 15px 30px -15px #9bb0cc;
      border: 1px solid #ffffff;
    }

    .position-title {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 12px;
      margin-bottom: 1.8rem;
    }
    .position-title h3 {
      font-weight: 800;
      font-size: clamp(1.3rem, 3.5vw, 1.8rem);
      color: #0f2a52;
      margin: 0;
    }
    .badge-vote-count {
      background: #f0f6ff;
      border-radius: 60px;
      padding: 6px 20px;
      font-weight: 600;
      color: #2563eb;
      border: 1px solid #c7dfff;
    }

    /* Candidate options - FULLY RESPONSIVE */
    .candidate-option {
      display: flex;
      align-items: center;
      padding: 1rem 1.2rem;
      border-radius: 100px;
      border: 2px solid #e9f0fa;
      margin-bottom: 1rem;
      transition: 0.1s;
      cursor: pointer;
      flex-wrap: wrap;
      gap: 15px;
    }
    
    @media (max-width: 600px) {
      .candidate-option {
        border-radius: 30px;
        padding: 1rem;
      }
    }
    
    .candidate-option:hover {
      background: #fafdff;
      border-color: #a5c6ff;
    }
    .candidate-option.selected {
      border-color: #2563eb;
      background: #ecf3fe;
      box-shadow: 0 5px 12px #b1d0ff80;
    }

    .candidate-option input[type="radio"] {
      appearance: none;
      -webkit-appearance: none;
      width: 26px;
      height: 26px;
      border: 2px solid #cbd5e1;
      border-radius: 26px;
      margin-right: 10px;
      position: relative;
      transition: 0.1s;
      flex-shrink: 0;
    }
    .candidate-option input[type="radio"]:checked {
      border-color: #2563eb;
      background: #2563eb;
      box-shadow: inset 0 0 0 5px white, 0 0 0 2px #2563eb;
    }

    .candidate-avatar-md {
      width: 52px;
      height: 52px;
      border-radius: 52px;
      background: #e2e8f0;
      background-size: cover;
      background-position: center;
      border: 2px solid white;
      box-shadow: 0 6px 14px rgba(0,35,70,0.1);
      flex-shrink: 0;
    }

    .candidate-details {
      flex: 1;
      min-width: 200px;
    }
    .candidate-details h5 {
      font-weight: 800;
      margin: 0;
      color: #0b2a4f;
      font-size: clamp(1rem, 2.5vw, 1.25rem);
    }
    .candidate-details .manifesto-small {
      color: #4b5b75;
      font-size: 0.9rem;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    /* Summary card */
    .summary-card {
      background: white;
      border-radius: 38px;
      padding: 1.8rem 2.2rem;
      margin-top: 2.5rem;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      box-shadow: 0 15px 25px -18px #6a84a8;
      border: 1px solid #ffffff;
    }
    
    .btn-vote {
      background: #1e3a8a;
      border: none;
      border-radius: 60px;
      padding: 16px 42px;
      font-weight: 700;
      font-size: 1.2rem;
      color: white;
      box-shadow: 0 12px 20px -10px #102a5e;
      transition: 0.2s;
      width: fit-content;
    }
    
    @media (max-width: 600px) {
      .btn-vote {
        width: 100%;
        padding: 16px 20px;
      }
      .summary-card {
        flex-direction: column;
        text-align: center;
      }
    }
    
    .btn-vote:hover:not(:disabled) {
      background: #2563eb;
      transform: scale(1.02);
    }
    .btn-vote:disabled {
      opacity: 0.6;
      cursor: not-allowed;
    }

    /* Footer note */
    .footer-note {
      text-align: center;
      margin: 2.5rem 0 1rem;
      color: #68748e;
      font-weight: 500;
    }

    /* Modal */
    .modal-content-modern {
      border: none;
      border-radius: 40px;
      padding: 1.5rem;
      background: #ffffff;
    }
    .modal-icon {
      width: 70px;
      height: 70px;
      background: #d9f0e1;
      border-radius: 70px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 1.2rem;
      font-size: 2.5rem;
      color: #0e7b32;
    }
    .confirm-btn {
      background: #1e3a8a;
      border-radius: 60px;
      padding: 14px;
      font-weight: 700;
      border: none;
      color: white;
    }
    .confirm-btn:hover {
      background: #2563eb;
    }

    /* Loading spinner */
    .spinner-border-sm {
      width: 1rem;
      height: 1rem;
      border-width: 0.2em;
    }
    
    /* Alert messages */
    .alert-custom {
      border-radius: 60px;
      padding: 1rem 1.5rem;
      margin-bottom: 1.5rem;
    }
  </style>
</head>
<body>

<!-- Student Navigation -->
<div class="student-nav">
  <div class="logo-area-small">
    <div class="logo-icon-small">
      <svg viewBox="0 0 24 24">
        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 4c1.1 0 2 .9 2 2s-.9 2-2 2-2-.9-2-2 .9-2 2-2zm0 13c-2.33 0-4.31-1.46-5.11-3.5h10.22c-.8 2.04-2.78 3.5-5.11 3.5z"/>
      </svg>
    </div>
    <div class="logo-text-small">VistaElect<span>student voting</span></div>
  </div>

  <div class="student-profile">
    <div class="student-avatar">
      <img src="<?php echo htmlspecialchars($user['profile_image']); ?>" alt="student">
      <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
    </div>
    <a href="logout.php" class="logout-badge"><i class="bi bi-box-arrow-right"></i> Logout</a>
  </div>
</div>

<!-- Voting Container -->
<div class="voting-container">

  <!-- Election header with timer -->
  <div class="election-header">
    <div>
      <h2>🗳️ <?php echo htmlspecialchars($election['title']); ?></h2>
      <span class="text-muted"><?php echo htmlspecialchars($election['description']); ?></span>
    </div>
    <div class="badge-time" id="timer">
      <i class="bi bi-hourglass-split"></i> 
      Voting ends in <?php echo $hours_remaining; ?>h <?php echo $minutes_remaining; ?>m
    </div>
  </div>

  <!-- Instructions -->
  <div class="instructions-card">
    <i class="bi bi-check-circle-fill"></i>
    <span>Select one candidate per position. You can change your choice until you submit. Votes are anonymous.</span>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger alert-custom">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>
      <?php echo $error; ?>
    </div>
  <?php endif; ?>

  <form id="votingForm" method="POST">
    <?php foreach ($positions as $position_id => $position): ?>
      <!-- Position Card -->
      <div class="position-card" data-position-id="<?php echo $position_id; ?>">
        <div class="position-title">
          <h3><?php echo htmlspecialchars($position['title']); ?></h3>
          <span class="badge-vote-count">choose <?php echo $position['max_candidates']; ?></span>
        </div>

        <?php foreach ($position['candidates'] as $candidate): ?>
          <label class="candidate-option">
            <input type="radio" 
                   name="votes[<?php echo $position_id; ?>]" 
                   value="<?php echo $candidate['candidate_id']; ?>"
                   data-position="<?php echo $position_id; ?>">
            <div class="candidate-avatar-md" style="background-image: url('<?php echo htmlspecialchars($candidate['photo_url']); ?>');"></div>
            <div class="candidate-details">
              <h5><?php echo htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']); ?></h5>
              <div class="manifesto-small">“<?php echo htmlspecialchars($candidate['manifesto']); ?>”</div>
            </div>
          </label>
        <?php endforeach; ?>
        
        <?php if (empty($position['candidates'])): ?>
          <div class="text-center py-4 text-muted">
            <i class="bi bi-info-circle fs-4"></i>
            <p class="mt-2">No candidates available for this position.</p>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <!-- Summary & Submit -->
    <div class="summary-card">
      <div class="summary-text">
        <i class="bi bi-check2-circle me-2 fs-4" style="color:#2563eb;"></i>
        You have selected <strong id="selectedCount">0</strong> of <?php echo $total_positions; ?> positions
      </div>
      <button type="button" class="btn-vote" id="castVoteBtn" data-bs-toggle="modal" data-bs-target="#confirmVoteModal">
        <i class="bi bi-check-lg me-2"></i>Cast vote
      </button>
    </div>

    <div class="footer-note">
      <i class="bi bi-shield-check me-1"></i> Your vote is private and secure. You cannot vote after submitting.
    </div>
  </form>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmVoteModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content modal-content-modern">
      <div class="modal-body text-center">
        <div class="modal-icon">
          <i class="bi bi-check-lg"></i>
        </div>
        <h4 class="fw-bold mb-3">Confirm your vote</h4>
        <p class="text-muted">You are about to cast your ballot for:</p>
        <div id="voteSummary" style="background:#f4f9ff; border-radius: 50px; padding: 1rem;" class="mb-4">
          <!-- Dynamic content will be inserted here -->
        </div>
        <p class="small text-secondary">You cannot change your vote after confirmation.</p>
        <div class="d-flex gap-2">
          <button class="btn w-100 btn-outline-secondary rounded-pill py-3" data-bs-dismiss="modal">Go back</button>
          <button class="btn w-100 btn-primary rounded-pill py-3 confirm-btn" id="confirmVoteBtn">
            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
            <span class="btn-text">Yes, confirm</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Toast Notification -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 11">
  <div id="voteToast" class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true" data-bs-autohide="true" data-bs-delay="3000">
    <div class="d-flex">
      <div class="toast-body">
        <i class="bi bi-check-circle-fill me-2"></i> Your vote has been recorded! Thank you.
      </div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const totalPositions = <?php echo $total_positions; ?>;
    const selectedCountEl = document.getElementById('selectedCount');
    const castVoteBtn = document.getElementById('castVoteBtn');
    const confirmBtn = document.getElementById('confirmVoteBtn');
    const voteSummary = document.getElementById('voteSummary');
    const votingForm = document.getElementById('votingForm');
    
    // Update selected count and modal summary
    function updateSelection() {
        const selectedRadios = document.querySelectorAll('input[type="radio"]:checked');
        const count = selectedRadios.length;
        selectedCountEl.textContent = count;
        
        // Enable/disable vote button
        castVoteBtn.disabled = count !== totalPositions;
        if (count === totalPositions) {
            castVoteBtn.classList.remove('disabled');
        } else {
            castVoteBtn.classList.add('disabled');
        }
        
        // Update visual selection
        document.querySelectorAll('.candidate-option').forEach(option => {
            option.classList.remove('selected');
        });
        
        selectedRadios.forEach(radio => {
            radio.closest('.candidate-option').classList.add('selected');
        });
    }
    
    // Add change event to all radio buttons
    document.querySelectorAll('input[type="radio"]').forEach(radio => {
        radio.addEventListener('change', updateSelection);
    });
    
    // Initial update
    updateSelection();
    
    // Prepare vote summary before showing modal
    castVoteBtn.addEventListener('click', function() {
        const selectedRadios = document.querySelectorAll('input[type="radio"]:checked');
        let summaryHtml = '';
        
        selectedRadios.forEach(radio => {
            const positionCard = radio.closest('.position-card');
            const positionTitle = positionCard.querySelector('h3').textContent.split('[')[0].trim();
            const candidateName = radio.closest('.candidate-option').querySelector('h5').textContent;
            summaryHtml += `<div><strong>${positionTitle}:</strong> ${candidateName}</div>`;
        });
        
        voteSummary.innerHTML = summaryHtml;
    });
    
    // Handle vote submission
    confirmBtn.addEventListener('click', function() {
        const spinner = this.querySelector('.spinner-border');
        const btnText = this.querySelector('.btn-text');
        
        // Show loading state
        spinner.classList.remove('d-none');
        btnText.textContent = ' Submitting...';
        this.disabled = true;
        
        // Collect form data
        const formData = new FormData(votingForm);
        formData.append('submit_vote', '1');
        formData.append('ajax', '1');
        
        // Submit via fetch
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Hide modal
                bootstrap.Modal.getInstance(document.getElementById('confirmVoteModal')).hide();
                
                // Show success toast
                const toast = new bootstrap.Toast(document.getElementById('voteToast'));
                toast.show();
                
                // Disable all inputs
                document.querySelectorAll('input[type="radio"]').forEach(radio => {
                    radio.disabled = true;
                });
                castVoteBtn.disabled = true;
                
                // Redirect after delay
                setTimeout(() => {
                    window.location.href = 'vote-confirmation.php';
                }, 2000);
            } else {
                alert('Error casting vote. Please try again.');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred. Please try again.');
        })
        .finally(() => {
            // Reset button state
            spinner.classList.add('d-none');
            btnText.textContent = 'Yes, confirm';
            confirmBtn.disabled = false;
        });
    });
    
    // Timer countdown (optional)
    function updateTimer() {
        const timerEl = document.getElementById('timer');
        if (!timerEl) return;
        
        // You can implement real-time countdown here if needed
        // For now, just static display
    }
    
    // Update timer every minute
    setInterval(updateTimer, 60000);
});
</script>

</body>
</html>