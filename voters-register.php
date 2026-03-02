<?php
// register.php - User Registration Page Only
session_start();

// If already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin-dashboard.php');
    } else {
        header('Location: voting.php');
    }
    exit();
}

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = new Database();
$conn = $db->getConnection();

$error = '';
$success = '';

// ============================================
// HANDLE SIGNUP FORM SUBMISSION
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    
    // Get form data
    $first_name = sanitize($_POST['first_name']);
    $last_name = sanitize($_POST['last_name']);
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    // Role is always 'student' for public registration
    $role = 'student';
    $agree_terms = isset($_POST['agree_terms']);
    
    // Validate input
    $errors = [];
    
    if (empty($first_name)) {
        $errors[] = 'First name is required.';
    }
    
    if (empty($last_name)) {
        $errors[] = 'Last name is required.';
    }
    
    if (empty($email)) {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    
    if (empty($password)) {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }
    
    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }
    
    if (!$agree_terms) {
        $errors[] = 'You must agree to the Terms of Service.';
    }
    
    // If no validation errors, proceed with registration
    if (empty($errors)) {
        // Check if email already exists
        $check_query = "SELECT user_id FROM users WHERE email = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param('s', $email);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $error = 'This email is already registered. Please use a different email or <a href="login.php">login</a>.';
        } else {
            // Hash the password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Set profile image for student
            $profile_image = 'https://images.unsplash.com/photo-1633332755192-727a05c4013d?w=100&h=100&fit=crop';
            
            // Insert new user (always as student)
            $insert_query = "INSERT INTO users (email, password, first_name, last_name, role, profile_image, is_active) 
                            VALUES (?, ?, ?, ?, ?, ?, 1)";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param('ssssss', $email, $hashed_password, $first_name, $last_name, $role, $profile_image);
            
            if ($insert_stmt->execute()) {
                $new_user_id = $conn->insert_id;
                
                // Log the registration
                logAction($conn, $new_user_id, 'registration', "New student registered successfully");
                
                $success = 'Registration successful! You can now <a href="login.php" class="alert-link">login with your credentials</a>.';
                
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    } else {
        $error = implode('<br>', $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vista Elect · Student Registration</title>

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
      position: relative;
      overflow-x: hidden;
      padding: 20px;
    }

    /* Animated background */
    .bg-animation {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      z-index: 0;
    }

    .bg-animation svg {
      position: absolute;
      width: 100%;
      height: 100%;
    }

    .bg-animation .path1 {
      fill: rgba(255,255,255,0.05);
      animation: float 20s ease-in-out infinite;
    }

    .bg-animation .path2 {
      fill: rgba(255,255,255,0.03);
      animation: float 25s ease-in-out infinite reverse;
    }

    @keyframes float {
      0%, 100% { transform: translate(0, 0) rotate(0deg); }
      33% { transform: translate(30px, -30px) rotate(5deg); }
      66% { transform: translate(-20px, 20px) rotate(-5deg); }
    }

    /* Register container */
    .register-container {
      width: 100%;
      max-width: 500px;
      padding: 20px;
      position: relative;
      z-index: 10;
      margin: 0 auto;
    }

    .register-card {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      border-radius: 40px;
      padding: 2.5rem 2rem;
      box-shadow: 0 35px 60px -25px rgba(0, 0, 0, 0.4);
      border: 1px solid rgba(255,255,255,0.3);
      transition: transform 0.3s ease;
    }

    .register-card:hover {
      transform: translateY(-5px);
    }

    /* Logo */
    .logo-area {
      display: flex;
      align-items: center;
      gap: 14px;
      margin-bottom: 1.5rem;
      justify-content: center;
    }

    .logo-icon {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      width: 60px;
      height: 60px;
      border-radius: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 15px 25px -8px rgba(102, 126, 234, 0.5);
    }

    .logo-icon svg {
      width: 34px;
      height: 34px;
      fill: white;
    }

    .logo-text {
      font-size: 2rem;
      font-weight: 800;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      line-height: 1.2;
    }
    .logo-text span {
      font-size: 0.8rem;
      color: #6b7280;
      display: block;
      -webkit-text-fill-color: #6b7280;
      background: none;
    }

    /* Header */
    .register-header {
      text-align: center;
      margin-bottom: 2rem;
    }

    .register-header h2 {
      font-weight: 700;
      color: #1f2937;
      font-size: 1.8rem;
      margin-bottom: 0.5rem;
    }

    .register-header p {
      color: #6b7280;
      font-weight: 500;
    }

    /* Alert messages */
    .alert-custom {
      border-radius: 60px;
      padding: 1rem 1.5rem;
      margin-bottom: 1.5rem;
      border: none;
      font-weight: 500;
    }

    .alert-success {
      background: #d1fae5;
      color: #065f46;
    }

    .alert-danger {
      background: #fee2e2;
      color: #991b1b;
    }

    .alert-link {
      color: #065f46;
      font-weight: 700;
      text-decoration: underline;
    }

    /* Form */
    .form-floating-custom {
      margin-bottom: 1.2rem;
    }
    .form-floating-custom label {
      font-weight: 600;
      color: #374151;
      margin-bottom: 8px;
      margin-left: 8px;
      display: block;
    }
    .input-wrapper {
      display: flex;
      align-items: center;
      background: white;
      border-radius: 60px;
      padding: 0 20px;
      border: 2px solid #e5e7eb;
      transition: all 0.3s ease;
    }
    .input-wrapper:focus-within {
      border-color: #667eea;
      box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
    }
    .input-wrapper i {
      color: #9ca3af;
      font-size: 1.3rem;
      margin-right: 12px;
      transition: color 0.3s ease;
    }
    .input-wrapper:focus-within i {
      color: #667eea;
    }
    .input-wrapper input {
      border: none;
      background: transparent;
      padding: 16px 0;
      font-weight: 500;
      width: 100%;
      outline: none;
    }

    /* Password toggle */
    .password-toggle {
      cursor: pointer;
      color: #9ca3af;
      transition: color 0.3s ease;
    }
    .password-toggle:hover {
      color: #667eea;
    }

    /* Password strength meter */
    .password-strength {
      margin-top: 8px;
    }
    .strength-bars {
      display: flex;
      gap: 5px;
      margin-bottom: 5px;
    }
    .strength-bar {
      height: 4px;
      flex: 1;
      background: #e5e7eb;
      border-radius: 4px;
      transition: all 0.3s ease;
    }
    .strength-bar.weak { background: #ef4444; }
    .strength-bar.medium { background: #f59e0b; }
    .strength-bar.strong { background: #10b981; }
    .strength-text {
      font-size: 0.8rem;
      color: #6b7280;
    }

    /* Terms checkbox */
    .terms-check {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 1.5rem 0;
    }
    .terms-check input[type="checkbox"] {
      width: 18px;
      height: 18px;
      cursor: pointer;
      accent-color: #667eea;
    }
    .terms-check label {
      color: #4b5563;
      font-size: 0.9rem;
    }
    .terms-check a {
      color: #667eea;
      text-decoration: none;
      font-weight: 600;
    }

    /* Register button */
    .btn-register {
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      border: none;
      border-radius: 60px;
      padding: 16px 20px;
      font-weight: 700;
      font-size: 1.1rem;
      color: white;
      width: 100%;
      transition: all 0.3s ease;
      box-shadow: 0 10px 20px -8px rgba(102, 126, 234, 0.6);
      position: relative;
      overflow: hidden;
    }
    .btn-register::before {
      content: '';
      position: absolute;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
      transition: left 0.5s ease;
    }
    .btn-register:hover::before {
      left: 100%;
    }
    .btn-register:hover {
      transform: translateY(-2px);
      box-shadow: 0 15px 25px -8px rgba(102, 126, 234, 0.8);
    }
    .btn-register:disabled {
      opacity: 0.7;
      cursor: not-allowed;
    }

    /* Login link */
    .login-link {
      text-align: center;
      margin-top: 1.5rem;
      color: #6b7280;
    }
    .login-link a {
      color: #667eea;
      font-weight: 600;
      text-decoration: none;
    }
    .login-link a:hover {
      text-decoration: underline;
    }

    /* Modal */
    .modal-content-modern {
      border: none;
      border-radius: 30px;
      padding: 1.5rem;
    }

    /* Responsive */
    @media (max-width: 480px) {
      .register-card {
        padding: 2rem 1.5rem;
      }
      .logo-text {
        font-size: 1.6rem;
      }
    }
  </style>
</head>
<body>

<!-- Animated Background -->
<div class="bg-animation">
  <svg viewBox="0 0 1200 800" xmlns="http://www.w3.org/2000/svg">
    <path class="path1" d="M0,400 C300,300 500,600 800,500 C1100,400 1200,200 1200,200 L1200,800 L0,800 Z" />
    <path class="path2" d="M0,500 C200,400 400,700 700,600 C1000,500 1200,300 1200,300 L1200,800 L0,800 Z" />
  </svg>
</div>

<!-- Register Container -->
<div class="register-container">
  <div class="register-card">
    <!-- Logo -->
    <div class="logo-area">
      <div class="logo-icon">
        <svg viewBox="0 0 24 24">
          <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 4c1.1 0 2 .9 2 2s-.9 2-2 2-2-.9-2-2 .9-2 2-2zm0 13c-2.33 0-4.31-1.46-5.11-3.5h10.22c-.8 2.04-2.78 3.5-5.11 3.5z"/>
        </svg>
      </div>
      <div class="logo-text">VistaElect<span>student registration</span></div>
    </div>

    <!-- Header -->
    <div class="register-header">
      <h2>Create Account</h2>
      <p>Register as a student to vote in elections</p>
    </div>

    <!-- Alert Messages -->
    <?php if ($error): ?>
      <div class="alert alert-custom alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-custom alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>
        <?php echo $success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <!-- SIGNUP FORM -->
    <form method="POST" action="" id="signupForm" onsubmit="return validateSignupForm()">
      <input type="hidden" name="signup" value="1">
      
      <div class="row">
        <div class="col-md-6">
          <div class="form-floating-custom">
            <label><i class="bi bi-person me-1"></i>First Name</label>
            <div class="input-wrapper">
              <i class="bi bi-person"></i>
              <input type="text" name="first_name" placeholder="John" value="<?php echo isset($_POST['first_name']) ? htmlspecialchars($_POST['first_name']) : ''; ?>" required>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-floating-custom">
            <label><i class="bi bi-person me-1"></i>Last Name</label>
            <div class="input-wrapper">
              <i class="bi bi-person"></i>
              <input type="text" name="last_name" placeholder="Doe" value="<?php echo isset($_POST['last_name']) ? htmlspecialchars($_POST['last_name']) : ''; ?>" required>
            </div>
          </div>
        </div>
      </div>

      <div class="form-floating-custom">
        <label><i class="bi bi-envelope me-1"></i>Email Address</label>
        <div class="input-wrapper">
          <i class="bi bi-envelope-fill"></i>
          <input type="email" name="email" placeholder="your@email.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
        </div>
      </div>

      <div class="form-floating-custom">
        <label><i class="bi bi-lock me-1"></i>Password</label>
        <div class="input-wrapper">
          <i class="bi bi-lock-fill"></i>
          <input type="password" name="password" id="signup_password" placeholder="••••••••" required onkeyup="checkPasswordStrength()">
          <i class="bi bi-eye-slash password-toggle" onclick="togglePasswordVisibility('signup_password', this)"></i>
        </div>
        <!-- Password strength meter -->
        <div class="password-strength">
          <div class="strength-bars">
            <div class="strength-bar" id="bar1"></div>
            <div class="strength-bar" id="bar2"></div>
            <div class="strength-bar" id="bar3"></div>
          </div>
          <div class="strength-text" id="strength-text">Enter a strong password (min. 8 chars with uppercase, lowercase & number)</div>
        </div>
      </div>

      <div class="form-floating-custom">
        <label><i class="bi bi-lock me-1"></i>Confirm Password</label>
        <div class="input-wrapper">
          <i class="bi bi-lock-fill"></i>
          <input type="password" name="confirm_password" id="confirm_password" placeholder="••••••••" required>
          <i class="bi bi-eye-slash password-toggle" onclick="togglePasswordVisibility('confirm_password', this)"></i>
        </div>
      </div>

      <div class="terms-check">
        <input type="checkbox" name="agree_terms" id="agree_terms" required>
        <label for="agree_terms">
          I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms of Service</a> and <a href="#" data-bs-toggle="modal" data-bs-target="#privacyModal">Privacy Policy</a>
        </label>
      </div>

      <button type="submit" class="btn-register" id="signupBtn">
        <span class="spinner-border spinner-border-sm d-none" role="status"></span>
        <span class="btn-text">Create Account</span>
      </button>
    </form>

    <div class="login-link">
      Already have an account? <a href="login.php">Sign In</a>
    </div>
  </div>
</div>

<!-- Terms Modal -->
<div class="modal fade" id="termsModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Terms of Service</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p>By using Vista Elect, you agree to:</p>
        <ul>
          <li>Provide accurate information</li>
          <li>Not share your account credentials</li>
          <li>Use the system only for legitimate voting purposes</li>
          <li>Respect the democratic process</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<!-- Privacy Modal -->
<div class="modal fade" id="privacyModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Privacy Policy</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p>Your data is protected and will only be used for election purposes. We never share your personal information with third parties.</p>
      </div>
    </div>
  </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Toggle password visibility
function togglePasswordVisibility(inputId, icon) {
    const input = document.getElementById(inputId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    }
}

// Check password strength
function checkPasswordStrength() {
    const password = document.getElementById('signup_password').value;
    const bar1 = document.getElementById('bar1');
    const bar2 = document.getElementById('bar2');
    const bar3 = document.getElementById('bar3');
    const strengthText = document.getElementById('strength-text');
    
    let strength = 0;
    
    // Length check
    if (password.length >= 8) strength++;
    
    // Contains lowercase
    if (password.match(/[a-z]+/)) strength++;
    
    // Contains uppercase
    if (password.match(/[A-Z]+/)) strength++;
    
    // Contains number
    if (password.match(/[0-9]+/)) strength++;
    
    // Contains special character
    if (password.match(/[$@#&!]+/)) strength++;
    
    // Reset bars
    bar1.className = 'strength-bar';
    bar2.className = 'strength-bar';
    bar3.className = 'strength-bar';
    
    // Set bars based on strength
    if (strength <= 2) {
        if (strength >= 1) bar1.classList.add('weak');
        strengthText.textContent = 'Weak password';
        strengthText.style.color = '#ef4444';
    } else if (strength <= 4) {
        bar1.classList.add('medium');
        bar2.classList.add('medium');
        strengthText.textContent = 'Medium password';
        strengthText.style.color = '#f59e0b';
    } else {
        bar1.classList.add('strong');
        bar2.classList.add('strong');
        bar3.classList.add('strong');
        strengthText.textContent = 'Strong password';
        strengthText.style.color = '#10b981';
    }
}

// Validate signup form
function validateSignupForm() {
    const password = document.getElementById('signup_password').value;
    const confirm = document.getElementById('confirm_password').value;
    const agree = document.getElementById('agree_terms').checked;
    
    if (password !== confirm) {
        alert('Passwords do not match!');
        return false;
    }
    
    if (!agree) {
        alert('You must agree to the Terms of Service');
        return false;
    }
    
    return true;
}

// Show loading spinner on form submit
document.getElementById('signupForm')?.addEventListener('submit', function(e) {
    if (!validateSignupForm()) {
        e.preventDefault();
        return false;
    }
    
    const btn = document.getElementById('signupBtn');
    const spinner = btn.querySelector('.spinner-border');
    const btnText = btn.querySelector('.btn-text');
    
    btn.disabled = true;
    spinner.classList.remove('d-none');
    btnText.textContent = ' Creating account...';
});

// Auto-hide alerts after 5 seconds
setTimeout(function() {
    document.querySelectorAll('.alert').forEach(function(alert) {
        const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
        bsAlert.close();
    });
}, 5000);
</script>

</body>
</html>