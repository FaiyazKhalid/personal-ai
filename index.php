<?php
// Security and error handling improvements
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors to users
ini_set('log_errors', 1);

// Start session for better state management
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Define constants for configuration
define('AI_API_KEY', '');
define('DB_HOST', 'localhost');
define('DB_NAME', '');
define('DB_USER', 'a');
define('DB_PASS', '');
define('UPLOAD_DIR', 'training_documents/'); // Base upload directory

// Available AI models
$available_models = [
    "cognitivecomputations/dolphin-mistral-24b-venice-edition:free",
    "openai/gpt-oss-20b:free",
    "z-ai/glm-4.5-air:free",
    "qwen/qwen3-coder:free",
    "moonshotai/kimi-k2:free",
    "google/gemma-3n-e2b-it:free",
    "tencent/hunyuan-a13b-instruct:free",
    "mistralai/mistral-small-3.2-24b-instruct:free",
    "moonshotai/kimi-dev-72b:free",
    "deepseek/deepseek-r1-0528-qwen3-8b:free",
    "deepseek/deepseek-r1-0528:free",
    "sarvamai/sarvam-m:free",
    "google/gemma-3n-e4b-it:free",
    "qwen/qwen3-4b:free",
    "qwen/qwen3-30b-a3b:free",
    "qwen/qwen3-8b:free",
    "qwen/qwen3-14b:free",
    "qwen/qwen3-235b-a22b:free",
    "tngtech/deepseek-r1t-chimera:free",
    "meta-llama/llama-3.3-70b-instruct:free",
    "google/gemini-2.0-flash-exp:free",
    "meta-llama/llama-3.1-405b-instruct:free"
];

// Set default model if not already set
if (!isset($_SESSION['ai_model'])) {
    $_SESSION['ai_model'] = $available_models[0];
}


// Get username from session
$username = $wo['user']['username'];
$logged_in = $username;

// Process requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    // Initialize response
    $response = [
        'status' => 400,
        'message' => 'Invalid request',
        'ai_response' => '',
        'records' => [],
        'debug' => []
    ];
    
    try {
        // Database connection with error handling
        $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if (!$conn) {
            throw new Exception('Database connection failed: ' . mysqli_connect_error());
        }
$username = $wo['user']['username'];

        // Check if user is logged in for training/file operations
        $requires_login = isset($_FILES['training_file']) || isset($_POST['train']);
        if ($requires_login && !$username) {
            throw new Exception('Please log in to use this feature.');
        }
        
        // Process file upload if provided
        if (isset($_FILES['training_file']) && $_FILES['training_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['training_file'];
            $file_name = basename($file['name']);
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $file_size = $file['size'];
            
            // Validate file type
            $allowed_extensions = ['pdf', 'docx', 'doc'];
            if (!in_array($file_ext, $allowed_extensions)) {
                throw new Exception('Invalid file type. Only PDF and DOCX files are allowed.');
            }
            
            // Validate file size (max 10MB)
            if ($file_size > 10 * 1024 * 1024) {
                throw new Exception('File size too large. Maximum size is 10MB.');
            }
            
            // Generate unique filename
            $unique_name = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file_name);
            $upload_path = UPLOAD_DIR . $username . '/' . $unique_name;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Store file info in database
                $safe_file_name = mysqli_real_escape_string($conn, $file_name);
                $safe_upload_path = mysqli_real_escape_string($conn, $upload_path);
                
                // Create training_documents table if it doesn't exist
                $create_table_sql = "CREATE TABLE IF NOT EXISTS training_documents (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    username VARCHAR(255) NOT NULL,
                    original_name VARCHAR(255) NOT NULL,
                    stored_name VARCHAR(255) NOT NULL,
                    file_path VARCHAR(500) NOT NULL,
                    file_type VARCHAR(10) NOT NULL,
                    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )";
                
                if (mysqli_query($conn, $create_table_sql)) {
                    $insert_sql = "INSERT INTO training_documents (username, original_name, stored_name, file_path, file_type) 
                                   VALUES ('$username', '$safe_file_name', '$unique_name', '$safe_upload_path', '$file_ext')";
                    
                    if (mysqli_query($conn, $insert_sql)) {
                        $response['status'] = 201;
                        $response['message'] = 'File uploaded successfully!';
                        $response['file_info'] = [
                            'name' => $file_name,
                            'path' => $upload_path,
                            'type' => $file_ext
                        ];
                    } else {
                        // Delete the file if database insertion failed
                        unlink($upload_path);
                        throw new Exception('File upload failed: ' . mysqli_error($conn));
                    }
                } else {
                    unlink($upload_path);
                    throw new Exception('Could not create database table: ' . mysqli_error($conn));
                }
            } else {
                throw new Exception('Failed to move uploaded file.');
            }
        }
        $username = $_SESSION['username'] ?? '';
$logged_in = $username;

        // Process training data if provided
        if (isset($_POST['train']) && !empty(trim($_POST['train']))) {
            $train = trim($_POST['train']);
            $safe_train = mysqli_real_escape_string($conn, $train);
            
            // Create ai_training table if it doesn't exist
            $create_training_table_sql = "CREATE TABLE IF NOT EXISTS ai_training (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(255) NOT NULL,
                content TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )";
            
            if (mysqli_query($conn, $create_training_table_sql)) {
                // Insert with username
                $username = $wo['user']['username'];
                $insert_sql = "INSERT INTO ai_training (username, content) VALUES ('$username', '$safe_train')";
    
                if (mysqli_query($conn, $insert_sql)) {
                    $response['status'] = 201;
                    $response['message'] = 'Training successful!';
                    
                    // Get latest records for this user
                    $sql = "SELECT * FROM ai_training WHERE username = '$username' ORDER BY id DESC LIMIT 10";
                    $result = mysqli_query($conn, $sql);
                    if ($result && mysqli_num_rows($result) > 0) {
                        while ($row = mysqli_fetch_assoc($result)) {
                            $response['records'][] = $row['content'];
                        }
                    }
                } else {
                    throw new Exception('Training failed: ' . mysqli_error($conn));
                }
            } else {
                throw new Exception('Could not create training table: ' . mysqli_error($conn));
            }
        }
        
        // Process query if provided
        if (isset($_POST['search_term']) && !empty(trim($_POST['search_term']))) {
            $query = trim($_POST['search_term']);
            $safe_query = mysqli_real_escape_string($conn, $query);
            
            // Enhanced search for relevant content with username filter if logged in
            if ($logged_in) {
                $sql = buildSearchQuery($safe_query, $username, $conn);
            } else {
                $sql = buildSearchQuery($safe_query, '', $conn);
            }
            
            $result = mysqli_query($conn, $sql);
            
            $dbText = "";
            $results_array = [];
            
            if ($result && mysqli_num_rows($result) > 0) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $results_array[] = $row['content'];
                }
                $dbText = implode("\n", $results_array);
            }
            
            // Get AI response
            $selected_model = $_SESSION['ai_model'];
            $response['ai_response'] = getAIResponse($dbText, $query, $selected_model);
            $response['status'] = 200;
            $response['records'] = $results_array;
            $response['debug'] = ['query' => $query, 'dbText' => $dbText, 'model' => $selected_model];
        }
        
        // Update model if provided
        if (isset($_POST['ai_model']) && in_array($_POST['ai_model'], $available_models)) {
            $_SESSION['ai_model'] = $_POST['ai_model'];
            $response['message'] = 'Model updated successfully';
        }
        
        mysqli_close($conn);
        
    } catch (Exception $e) {
        $response['status'] = 500;
        $response['message'] = $e->getMessage();
    }
    
    echo json_encode($response);
    exit();
}

// Function to build enhanced search query with optional username filtering
function buildSearchQuery(string $query, string $username, $conn): string {
    $query = mysqli_real_escape_string($conn, $query);
    $query_lower = strtolower($query);
    
    // Base query with optional username filter
    $base_query = "SELECT * FROM ai_training";
    if (!empty($username)) {
        $safe_username = mysqli_real_escape_string($conn, $username);
        $base_query .= " WHERE username = '$safe_username'";
    } else {
        $base_query .= " WHERE 1=1";
    }
    
    // Check if query is about counting appointments
    if (preg_match('/(how many|count|number of|total).*appointment/i', $query_lower)) {
        return $base_query . " AND LOWER(content) LIKE '%appointment%'";
    }
    
    // Check if query is about appointments in general
    if (preg_match('/appointment/i', $query_lower)) {
        return $base_query . " AND LOWER(content) LIKE '%appointment%'";
    }
    
    // Check if query is about specific types of appointments
    if (preg_match('/(doctor|dentist|lawyer|meeting|consultation)/i', $query_lower, $matches)) {
        $type = strtolower($matches[1]);
        return $base_query . " AND LOWER(content) LIKE '%appointment%' AND LOWER(content) LIKE '%$type%'";
    }
    
    // Check if query is about scheduling
    if (preg_match('/(schedule|book|make|set up|create).*appointment/i', $query_lower)) {
        return $base_query . " AND LOWER(content) LIKE '%appointment%' AND (LOWER(content) LIKE '%schedule%' OR LOWER(content) LIKE '%book%' OR LOWER(content) LIKE '%create%')";
    }
    
    // Check if query is about canceling appointments
    if (preg_match('/(cancel|reschedule|change|postpone).*appointment/i', $query_lower)) {
        return $base_query . " AND LOWER(content) LIKE '%appointment%' AND (LOWER(content) LIKE '%cancel%' OR LOWER(content) LIKE '%reschedule%' OR LOWER(content) LIKE '%change%')";
    }
    
    // Default search for other queries
    $search_terms = explode(' ', $query);
    $where_conditions = [];
    
    foreach ($search_terms as $term) {
        if (strlen($term) > 2) { // Only search for terms longer than 2 characters
            $where_conditions[] = "content LIKE '%$term%'";
        }
    }
    
    if (count($where_conditions) > 0) {
        return $base_query . " AND (" . implode(' OR ', $where_conditions) . ")";
    }
    
    // Fallback if no conditions were created
    return $base_query . " AND content LIKE '%$query%'";
}

// Function to get AI response
function getAIResponse(string $dbText, string $query, string $model): string {
    $ch = curl_init("https://openrouter.ai/api/v1/chat/completions");
    
    // Enhanced system prompt to better handle appointment queries
    $system_prompt = 'You are a helpful legal assistant. Use the database text provided to answer. ';
    $system_prompt .= 'If the user is asking about counting appointments, try to estimate based on the available data. ';
    $system_prompt .= 'If relevant info is missing, provide from your own knowledge and mention that you\'ve also consulted your training database.';
    
    $messages = [
        ['role' => 'system', 'content' => $system_prompt],
        ['role' => 'user', 'content' => "Database text:\n" . $dbText . "\n\nUser question: " . $query]
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.3
        ]),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . AI_API_KEY
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FAILONERROR => true
    ]);

    $result = curl_exec($ch);
    
    if (curl_errno($ch)) {
        $error = curl_error($ch);
        curl_close($ch);
        return "Sorry, I encountered an error: " . $error;
    }
    
    curl_close($ch);
    
    $data = json_decode($result, true);
    return $data['choices'][0]['message']['content'] ?? "I'm having trouble processing your request at the moment. Please try again.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Advocatepedia - AI Assistant</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
 <style>
    :root {
      --ds-primary: #0d6efd;
      --ds-primary-dark: #0a58ca;
      --ds-secondary: #6c757d;
      --ds-accent: #4cc9f0;
      --ds-bg-dark: #121212;
      --ds-bg-card: #1e1e1e;
      --ds-bg-input: #2d2d2d;
      --ds-text-primary: #ffffff;
      --ds-text-secondary: #b3b3b3;
      --ds-border: #404040;
      --ds-success: #198754;
      --ds-warning: #ffc107;
      --ds-danger: #dc3545;
      --ds-border-radius: 8px;
      --ds-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
      --ds-transition: all 0.2s ease;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
    }

    body {
      background: var(--ds-bg-dark);
      color: var(--ds-text-primary);
      min-height: 100vh;
      line-height: 1.6;
    }

    .ds-container {
      max-width: 1400px;
      margin: 0 auto;
      padding: 20px;
    }

    .ds-header {
      text-align: center;
      padding: 2rem 0 3rem;
      position: relative;
      overflow: hidden;
    }

    .ds-header::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 1px;
      background: linear-gradient(90deg, transparent 0%, var(--ds-primary) 50%, transparent 100%);
    }

    .ds-logo {
      font-size: 2.8rem;
      font-weight: 800;
      background: linear-gradient(135deg, var(--ds-primary) 0%, var(--ds-accent) 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      margin-bottom: 0.5rem;
      display: inline-block;
    }

    .ds-subtitle {
      color: var(--ds-text-secondary);
      font-size: 1.1rem;
      font-weight: 300;
      max-width: 600px;
      margin: 0 auto;
    }

    .ds-user-info {
      margin: 10px 0;
      padding: 8px 16px;
      background: rgba(13, 110, 253, 0.1);
      border-radius: 20px;
      display: inline-block;
      font-size: 0.9rem;
    }

    .ds-main {
      display: grid;
      grid-template-columns: 1fr 1.2fr;
      gap: 24px;
      margin-bottom: 2rem;
    }

    @media (max-width: 1024px) {
      .ds-main {
        grid-template-columns: 1fr;
      }
    }

    .ds-card {
      background: var(--ds-bg-card);
      border-radius: var(--ds-border-radius);
      padding: 24px;
      box-shadow: var(--ds-shadow);
      border: 1px solid var(--ds-border);
    }

    .ds-controls {
      display: flex;
      flex-direction: column;
      gap: 20px;
      margin-bottom: 24px;
    }

    .ds-model-selector {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .ds-label {
      font-weight: 600;
      font-size: 0.9rem;
      color: var(--ds-text-secondary);
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .ds-select {
      padding: 12px 16px;
      background: var(--ds-bg-input);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-border-radius);
      color: var(--ds-text-primary);
      font-size: 0.95rem;
      transition: var(--ds-transition);
      cursor: pointer;
    }

    .ds-select:focus {
      outline: none;
      border-color: var(--ds-primary);
      box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
    }

    .ds-stats {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
    }

    .ds-stat {
      background: var(--ds-bg-input);
      padding: 12px;
      border-radius: var(--ds-border-radius);
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.9rem;
    }

    .ds-stat i {
      color: var(--ds-primary);
      font-size: 1.1rem;
    }

    .ds-search-form {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .ds-input {
      padding: 14px 16px;
      background: var(--ds-bg-input);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-border-radius);
      color: var(--ds-text-primary);
      font-size: 1rem;
      transition: var(--ds-transition);
    }

    .ds-input:focus {
      outline: none;
      border-color: var(--ds-primary);
      box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
    }

    .ds-btn {
      padding: 14px 24px;
      background: var(--ds-primary);
      color: white;
      border: none;
      border-radius: var(--ds-border-radius);
      font-weight: 600;
      font-size: 1rem;
      cursor: pointer;
      transition: var(--ds-transition);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
    }

    .ds-btn:hover {
      background: var(--ds-primary-dark);
      transform: translateY(-1px);
    }

    .ds-btn-secondary {
      background: transparent;
      border: 1px solid var(--ds-border);
      color: var(--ds-text-secondary);
    }

    .ds-btn-secondary:hover {
      background: rgba(255, 255, 255, 0.05);
      color: var(--ds-text-primary);
    }

    .ds-training {
      margin-top: 24px;
    }

    .ds-section-title {
      font-size: 1.2rem;
      font-weight: 600;
      margin-bottom: 16px;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .ds-section-title i {
      color: var(--ds-primary);
    }

    .ds-tips {
      margin-top: 24px;
    }

    .ds-tip-list {
      list-style: none;
    }

    .ds-tip-item {
      padding: 12px;
      background: var(--ds-bg-input);
      margin-bottom: 8px;
      border-radius: var(--ds-border-radius);
      border-left: 3px solid var(--ds-primary);
      font-size: 0.9rem;
    }

    .ds-response {
      height: 100%;
      display: flex;
      flex-direction: column;
    }

    .ds-response-content {
      flex: 1;
      background: var(--ds-bg-input);
      padding: 20px;
      border-radius: var(--ds-border-radius);
      margin-bottom: 24px;
      min-height: 300px;
      overflow-y: auto;
      line-height: 1.7;
      position: relative;
    }

    .ds-response-placeholder {
      color: var(--ds-text-secondary);
      font-style: italic;
    }

    .ds-results {
      background: var(--ds-bg-input);
      padding: 20px;
      border-radius: var(--ds-border-radius);
      border-left: 4px solid var(--ds-accent);
    }

    .ds-record-list {
      list-style: none;
      margin-top: 16px;
    }

    .ds-record-item {
      padding: 12px;
      background: rgba(255, 255, 255, 0.05);
      margin-bottom: 10px;
      border-radius: var(--ds-border-radius);
      font-size: 0.9rem;
      border-left: 3px solid var(--ds-accent);
      transition: var(--ds-transition);
    }

    .ds-record-item:hover {
      background: rgba(255, 255, 255, 0.08);
    }

    .ds-loading {
      display: inline-block;
      width: 20px;
      height: 20px;
      border: 2px solid rgba(13, 110, 253, 0.3);
      border-radius: 50%;
      border-top-color: var(--ds-primary);
      animation: ds-spin 1s ease-in-out infinite;
    }

    @keyframes ds-spin {
      to { transform: rotate(360deg); }
    }

    .ds-notification {
      position: fixed;
      top: 20px;
      right: 20px;
      padding: 16px 20px;
      background: var(--ds-success);
      color: white;
      border-radius: var(--ds-border-radius);
      box-shadow: var(--ds-shadow);
      transform: translateX(100%);
      transition: transform 0.3s ease;
      z-index: 1000;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .ds-notification.show {
      transform: translateX(0);
    }

    .ds-notification.error {
      background: var(--ds-danger);
    }

    .ds-footer {
      text-align: center;
      padding: 1.5rem;
      color: var(--ds-text-secondary);
      font-size: 0.9rem;
      border-top: 1px solid var(--ds-border);
    }

    @media (max-width: 768px) {
      .ds-container {
        padding: 15px;
      }
      
      .ds-logo {
        font-size: 2.2rem;
      }
      
      .ds-stats {
        grid-template-columns: 1fr;
      }
      
      .ds-main {
        gap: 16px;
      }
    }

    /* Unique decorative elements */
    .ds-pulse {
      display: inline-block;
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: var(--ds-primary);
      box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.7);
      animation: ds-pulse 2s infinite;
      margin-left: 8px;
    }

    @keyframes ds-pulse {
      0% {
        box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.7);
      }
      70% {
        box-shadow: 0 0 0 10px rgba(13, 110, 253, 0);
      }
      100% {
        box-shadow: 0 0 0 0 rgba(13, 110, 253, 0);
      }
    }

    .theme-toggle {
      position: absolute;
      top: 20px;
      right: 20px;
      padding: 10px 18px;
      border: none;
      border-radius: 30px;
      font-size: 1rem;
      cursor: pointer;
      font-weight: 600;
      transition: background 0.3s, color 0.3s;
      background: var(--ds-primary);
      color: white;
      z-index: 10;
    }

    .theme-toggle:hover {
      background: var(--ds-primary-dark);
    }
     
    .ds-file-upload {
      margin-top: 24px;
      padding-top: 24px;
      border-top: 1px solid var(--ds-border);
    }
    
    .ds-file-input {
      display: none;
    }
    
    .ds-file-label {
      display: block;
      padding: 14px 16px;
      background: var(--ds-bg-input);
      border: 2px dashed var(--ds-border);
      border-radius: var(--ds-border-radius);
      color: var(--ds-text-secondary);
      text-align: center;
      cursor: pointer;
      transition: var(--ds-transition);
      margin-bottom: 16px;
    }
    
    .ds-file-label:hover {
      border-color: var(--ds-primary);
      color: var(--ds-text-primary);
    }
    
    .ds-file-label i {
      margin-right: 8px;
    }
    
    .ds-file-info {
      font-size: 0.9rem;
      color: var(--ds-text-secondary);
      text-align: center;
      margin-bottom: 16px;
    }
    
    .ds-uploaded-files {
      margin-top: 16px;
    }
    
    .ds-file-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px;
      background: var(--ds-bg-input);
      border-radius: var(--ds-border-radius);
      margin-bottom: 8px;
    }
    
    .ds-file-icon {
      margin-right: 10px;
      color: var(--ds-primary);
    }
    
    .ds-file-name {
      flex: 1;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    
    .ds-file-remove {
      color: var(--ds-danger);
      cursor: pointer;
      margin-left: 10px;
    }
    
    .ds-progress-bar {
      height: 4px;
      background: var(--ds-border);
      border-radius: 2px;
      margin-top: 8px;
      overflow: hidden;
    }
    
    .ds-progress-fill {
      height: 100%;
      background: var(--ds-primary);
      width: 0%;
      transition: width 0.3s ease;
    }
    
    /* New styles for response actions */
    .ds-response-actions {
      position: absolute;
      top: 10px;
      right: 10px;
      display: flex;
      gap: 8px;
      opacity: 0.7;
      transition: opacity 0.3s ease;
    }
    
    .ds-response-content:hover .ds-response-actions {
      opacity: 1;
    }
    
    .ds-response-btn {
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid var(--ds-border);
      border-radius: 4px;
      padding: 6px 10px;
      color: var(--ds-text-secondary);
      cursor: pointer;
      font-size: 0.8rem;
      display: flex;
      align-items: center;
      gap: 4px;
      transition: all 0.2s ease;
    }
    
    .ds-response-btn:hover {
      background: var(--ds-primary);
      color: white;
      border-color: var(--ds-primary);
    }
    
    .ds-response-edit {
      display: none;
      margin-top: 15px;
    }
    
    .ds-response-edit textarea {
      width: 100%;
      min-height: 150px;
      padding: 12px;
      background: var(--ds-bg-input);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-border-radius);
      color: var(--ds-text-primary);
      font-size: 0.95rem;
      resize: vertical;
    }
    
    .ds-response-edit-actions {
      display: flex;
      gap: 10px;
      margin-top: 10px;
      justify-content: flex-end;
    }
  </style>
</head>
<body>
  <div class="ds-container">
    <header class="ds-header">
      <h1 class="ds-logo">Advocatepedia</h1>
      <p class="ds-subtitle">Your intelligent legal assistant powered by AI <span class="ds-pulse"></span></p>
       <form class="ds-search-form" id="aiForm">
            <input type="text" class="ds-input" id="searchInput" name="search_term" placeholder="Ask me anything about legal matters..." required>
            <button type="submit" class="ds-btn" id="searchBtn">
              <i class="fas fa-paper-plane"></i> Ask Question
            </button>
          </form>
      <?php $username= $wo['user']['username']; if (!empty($username)): ?>
        <div class="ds-user-info">
          <i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($username); ?>
        </div>
      <?php else: ?>
        <div class="ds-user-info" style="background: var(--ds-danger);">
          <i class="fas fa-exclamation-triangle"></i> Not logged in. Some features may be limited.
        </div>
      <?php endif; ?>
      
      <button class="theme-toggle" id="themeToggle">ðŸŒ™ Light Mode</button>
      <div class="ds-model-selector">
            <label class="ds-label"><i class="fas fa-brain"></i> AI Model</label>
            <select class="ds-select" id="ai_model" name="ai_model">
              <?php foreach ($available_models as $model): ?>
                <option value="<?php echo $model; ?>" <?php echo ($model === $_SESSION['ai_model']) ? 'selected' : ''; ?>>
                  <?php echo explode('/', $model)[1]; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          
    </header>
    <?php $username= $wo['user']['username'];  if (!empty($username)): ?> 
    <main class="ds-main">
      <div class="ds-card">
        <div class="ds-controls">
          
         
        </div>
        
        <div class="ds-training">
          <h3 class="ds-section-title"><i class="fas fa-graduation-cap"></i> Enhance Knowledge Base</h3>
          <form class="ds-search-form" id="trainForm">
            <input type="text" class="ds-input" id="trainInput" name="train" placeholder="Add new information to the knowledge base..." required>
            <button type="submit" class="ds-btn ds-btn-secondary">
              <i class="fas fa-plus"></i> Add Training Data
            </button>
          </form>
        </div>
        
        <div class="ds-file-upload">
          <h3 class="ds-section-title"><i class="fas fa-file-upload"></i> Upload Training Documents</h3>
          <form id="fileUploadForm" enctype="multipart/form-data">
            <input type="file" class="ds-file-input" id="fileInput" name="training_file" accept=".pdf,.docx,.doc">
            <label for="fileInput" class="ds-file-label">
              <i class="fas fa-cloud-upload-alt"></i> Choose PDF or DOCX files
            </label>
            <p class="ds-file-info">Maximum file size: 10MB. Files will be stored in your personal directory.</p>
            <button type="button" class="ds-btn ds-btn-secondary" id="uploadBtn">
              <i class="fas fa-upload"></i> Upload File
            </button>
          </form>
          
          <div class="ds-progress-bar" id="progressBar" style="display: none;">
            <div class="ds-progress-fill" id="progressFill"></div>
          </div>
          
          <div class="ds-uploaded-files" id="uploadedFiles">
            <!-- Uploaded files will appear here -->
          </div>
        </div>
        
        <div class="ds-tips">
          <h3 class="ds-section-title"><i class="fas fa-lightbulb"></i> Usage Tips</h3>
          <ul class="ds-tip-list">
            <li class="ds-tip-item">Add specific legal information to improve response accuracy</li>
            <li class="ds-tip-item">Upload PDF/DOCX files with legal documents for reference</li>
            <li class="ds-tip-item">Ask about appointments, cases, or legal procedures</li>
            <li class="ds-tip-item">Different AI models may provide varying perspectives</li>
          </ul>
        </div>
      </div>
      <?php endif; ?> 
      <div class="ds-card ds-response">
        <h3 class="ds-section-title"><i class="fas fa-analysis"></i> AI Analysis</h3>
        <div class="ds-response-content" id="responseContent">
          <p class="ds-response-placeholder">Your analysis will appear here. Ask me anything about legal matters!</p>
          <div class="ds-response-actions" style="display: none;">
            <button class="ds-response-btn" id="copyResponseBtn" title="Copy response">
              <i class="fas fa-copy"></i> Copy
            </button>
            <button class="ds-response-btn" id="editResponseBtn" title="Edit response">
              <i class="fas fa-edit"></i> Edit
            </button>
            <button class="ds-response-btn" id="trainResponseBtn" title="Submit to train AI">
              <i class="fas fa-graduation-cap"></i> Train AI
            </button>
          </div>
          <div class="ds-response-edit" id="responseEdit">
            <textarea id="responseEditTextarea"></textarea>
            <div class="ds-response-edit-actions">
              <button class="ds-btn ds-btn-secondary" id="cancelEditBtn">Cancel</button>
              <button class="ds-btn" id="saveEditBtn">Save Changes</button>
            </div>
          </div>
        </div>
        
        <h3 class="ds-section-title"><i class="fas fa-database"></i> Knowledge Base Results</h3>
        <div class="ds-results" id="dbResults">
          <p>No relevant records found yet. Add training data to improve responses.</p>
        </div>
      </div>
    </main>
    
    <footer class="ds-footer">
      <p>Advocatepedia AI Assistant &copy; 2023 | Secure, Reliable Legal Research</p>
    </footer>
  </div>
  
  <div class="ds-notification" id="notification">
    <i class="fas fa-check-circle"></i>
    <span id="notification-text"></span>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const aiForm = document.getElementById('aiForm');
      const trainForm = document.getElementById('trainForm');
      const fileUploadForm = document.getElementById('fileUploadForm');
      const fileInput = document.getElementById('fileInput');
      const uploadBtn = document.getElementById('uploadBtn');
      const progressBar = document.getElementById('progressBar');
      const progressFill = document.getElementById('progressFill');
      const uploadedFiles = document.getElementById('uploadedFiles');
      const modelSelector = document.getElementById('ai_model');
      const responseContent = document.getElementById('responseContent');
      const dbResults = document.getElementById('dbResults');
      const notification = document.getElementById('notification');
      const notificationText = document.getElementById('notification-text');
      const themeToggle = document.getElementById('themeToggle');
      
      // New elements for response actions
      const responseActions = document.querySelector('.ds-response-actions');
      const copyResponseBtn = document.getElementById('copyResponseBtn');
      const editResponseBtn = document.getElementById('editResponseBtn');
      const trainResponseBtn = document.getElementById('trainResponseBtn');
      const responseEdit = document.getElementById('responseEdit');
      const responseEditTextarea = document.getElementById('responseEditTextarea');
      const cancelEditBtn = document.getElementById('cancelEditBtn');
      const saveEditBtn = document.getElementById('saveEditBtn');
      
      // Show notification
      function showNotification(message, isSuccess = true) {
        notificationText.textContent = message;
        notification.className = 'ds-notification' + (isSuccess ? '' : ' error');
        notification.classList.add('show');
        
        setTimeout(() => {
          notification.classList.remove('show');
        }, 3000);
      }
      
      // Update model
      modelSelector.addEventListener('change', function() {
        const formData = new FormData();
        formData.append('ai_model', this.value);
        
        fetch('', {
          method: 'POST',
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          if (data.status >= 200 && data.status < 300) {
            showNotification('AI model changed to ' + this.selectedOptions[0].text);
          } else {
            showNotification('Error changing model: ' + data.message, false);
          }
        })
        .catch(error => {
          showNotification('Network error: ' + error, false);
        });
      });
      
      // Handle query form submission
      aiForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('ai_model', modelSelector.value);
        
        responseContent.innerHTML = '<div class="ds-loading"></div> Analyzing your legal question...';
        
        fetch('', {
          method: 'POST',
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          if (data.status >= 200 && data.status < 300) {
            responseContent.innerHTML = `
              <p>${data.ai_response.replace(/\n/g, '<br>')}</p>
              <div class="ds-response-actions">
                <button class="ds-response-btn" id="copyResponseBtn" title="Copy response">
                  <i class="fas fa-copy"></i> Copy
                </button>
                <button class="ds-response-btn" id="editResponseBtn" title="Edit response">
                  <i class="fas fa-edit"></i> Edit
                </button>
                <button class="ds-response-btn" id="trainResponseBtn" title="Submit to train AI">
                  <i class="fas fa-graduation-cap"></i> Train AI
                </button>
              </div>
              <div class="ds-response-edit" id="responseEdit">
                <textarea id="responseEditTextarea">${data.ai_response}</textarea>
                <div class="ds-response-edit-actions">
                  <button class="ds-btn ds-btn-secondary" id="cancelEditBtn">Cancel</button>
                  <button class="ds-btn" id="saveEditBtn">Save Changes</button>
                </div>
              </div>
            `;
            
            // Reattach event listeners to the new buttons
            document.getElementById('copyResponseBtn').addEventListener('click', copyResponse);
            document.getElementById('editResponseBtn').addEventListener('click', editResponse);
            document.getElementById('trainResponseBtn').addEventListener('click', trainResponse);
            document.getElementById('cancelEditBtn').addEventListener('click', cancelEdit);
            document.getElementById('saveEditBtn').addEventListener('click', saveEdit);
            
            if (data.records && data.records.length) {
              dbResults.innerHTML = `
                <p>Found ${data.records.length} relevant record(s) in our knowledge base:</p>
                <ul class="ds-record-list">
                  ${data.records.map(r => `<li class="ds-record-item">${r}</li>`).join('')}
                </ul>
              `;
            } else {
              dbResults.innerHTML = '<p>No relevant records found in the knowledge base.</p>';
            }
          } else {
            responseContent.innerHTML = `<p>Error: ${data.message}</p>`;
            showNotification('Error: ' + data.message, false);
          }
        })
        .catch(error => {
          responseContent.innerHTML = '<p>Sorry, there was a network error. Please try again.</p>';
          showNotification('Network error: ' + error, false);
        });
      });
      
      // Handle training form submission
      trainForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        const trainInput = document.getElementById('trainInput');
        
        fetch('', {
          method: 'POST',
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          if (data.status >= 200 && data.status < 300) {
            showNotification('Training successful! Knowledge base updated.');
            trainInput.value = '';
            
            if (data.records && data.records.length) {
              dbResults.innerHTML = `
                <p>Latest records:</p>
                <ul class="ds-record-list">
                  ${data.records.map(r => `<li class="ds-record-item">${r}</li>`).join('')}
                </ul>
              `;
            }
          } else {
            showNotification('Training failed: ' + data.message, false);
          }
        })
        .catch(error => {
          showNotification('Network error: ' + error, false);
        });
      });
      
      // Handle file upload
      uploadBtn.addEventListener('click', function() {
        if (!fileInput.files || fileInput.files.length === 0) {
          showNotification('Please select a file to upload', false);
          return;
        }
        
        const file = fileInput.files[0];
        const formData = new FormData();
        formData.append('training_file', file);
        
        // Show progress bar
        progressBar.style.display = 'block';
        progressFill.style.width = '0%';
        
        const xhr = new XMLHttpRequest();
        
        // Track upload progress
        xhr.upload.addEventListener('progress', function(e) {
          if (e.lengthComputable) {
            const percentComplete = (e.loaded / e.total) * 100;
            progressFill.style.width = percentComplete + '%';
          }
        });
        
        xhr.addEventListener('load', function() {
          progressBar.style.display = 'none';
          
          try {
            const data = JSON.parse(xhr.responseText);
            
            if (data.status >= 200 && data.status < 300) {
              showNotification('File uploaded successfully!');
              
              // Add to uploaded files list
              const fileItem = document.createElement('div');
              fileItem.className = 'ds-file-item';
              
              // Get file icon based on type
              let fileIcon = 'fa-file';
              if (data.file_info.type === 'pdf') fileIcon = 'fa-file-pdf';
              if (data.file_info.type === 'docx' || data.file_info.type === 'doc') fileIcon = 'fa-file-word';
              
              fileItem.innerHTML = `
                <div style="display: flex; align-items: center; flex: 1;">
                  <i class="fas ${fileIcon} ds-file-icon"></i>
                  <span class="ds-file-name">${data.file_info.name}</span>
                </div>
                <span class="ds-file-remove" onclick="this.parentElement.remove()">
                  <i class="fas fa-times"></i>
                </span>
              `;
              
              uploadedFiles.appendChild(fileItem);
              fileInput.value = '';
            } else {
              showNotification('Upload failed: ' + data.message, false);
            }
          } catch (e) {
            showNotification('Error parsing server response', false);
          }
        });
        
        xhr.addEventListener('error', function() {
          progressBar.style.display = 'none';
          showNotification('Network error during upload', false);
        });
        
        xhr.open('POST', '', true);
        xhr.send(formData);
      });

      // Theme toggle functionality
      themeToggle.addEventListener('click', function() {
        const isDark = document.body.style.getPropertyValue('--ds-bg-dark') === '#121212' || 
                      document.body.style.getPropertyValue('--ds-bg-dark') === '';
        
        if (isDark) {
          // Switch to light theme
          document.body.style.setProperty('--ds-bg-dark', '#f8f9fa');
          document.body.style.setProperty('--ds-bg-card', '#ffffff');
          document.body.style.setProperty('--ds-bg-input', '#f1f3f5');
          document.body.style.setProperty('--ds-text-primary', '#212529');
          document.body.style.setProperty('--ds-text-secondary', '#6c757d');
          document.body.style.setProperty('--ds-border', '#dee2e6');
          themeToggle.textContent = 'ðŸŒ™ Dark Mode';
        } else {
          // Switch to dark theme (default)
          document.body.style.setProperty('--ds-bg-dark', '#121212');
          document.body.style.setProperty('--ds-bg-card', '#1e1e1e');
          document.body.style.setProperty('--ds-bg-input', '#2d2d2d');
          document.body.style.setProperty('--ds-text-primary', '#ffffff');
          document.body.style.setProperty('--ds-text-secondary', '#b3b3b3');
          document.body.style.setProperty('--ds-border', '#404040');
          themeToggle.textContent = 'ðŸŒž Light Mode';
        }
      });
      
      // Response action functions
      function copyResponse() {
        const responseText = responseContent.querySelector('p').innerText;
        navigator.clipboard.writeText(responseText)
          .then(() => {
            showNotification('Response copied to clipboard!');
          })
          .catch(err => {
            showNotification('Failed to copy: ' + err, false);
          });
      }
      
      function editResponse() {
        const responseText = responseContent.querySelector('p').innerText;
        responseEditTextarea.value = responseText;
        responseEdit.style.display = 'block';
        responseContent.querySelector('p').style.display = 'none';
        responseActions.style.display = 'none';
      }
      
      function trainResponse() {
        const responseText = responseContent.querySelector('p').innerText;
        document.getElementById('trainInput').value = responseText;
        document.getElementById('trainInput').focus();
        showNotification('Response loaded into training field. Click "Add Training Data" to submit.');
      }
      
      function cancelEdit() {
        responseEdit.style.display = 'none';
        responseContent.querySelector('p').style.display = 'block';
        responseActions.style.display = 'flex';
      }
      
      function saveEdit() {
        const editedText = responseEditTextarea.value;
        responseContent.querySelector('p').innerHTML = editedText.replace(/\n/g, '<br>');
        responseEdit.style.display = 'none';
        responseContent.querySelector('p').style.display = 'block';
        responseActions.style.display = 'flex';
        showNotification('Response edited successfully!');
      }
      
      // Attach event listeners to response action buttons
      if (copyResponseBtn) copyResponseBtn.addEventListener('click', copyResponse);
      if (editResponseBtn) editResponseBtn.addEventListener('click', editResponse);
      if (trainResponseBtn) trainResponseBtn.addEventListener('click', trainResponse);
      if (cancelEditBtn) cancelEditBtn.addEventListener('click', cancelEdit);
      if (saveEditBtn) saveEditBtn.addEventListener('click', saveEdit);
    });
  </script>
</body>
</html>
