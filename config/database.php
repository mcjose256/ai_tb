<?php
/**
 * Database Configuration File
 * This file establishes connection to MySQL database
 */

// Database credentials
define('DB_HOST', 'localhost');        // MySQL server (always localhost for XAMPP)
define('DB_USER', 'root');             // Default XAMPP MySQL user
define('DB_PASS', '');                 // Default XAMPP has no password
define('DB_NAME', 'tb_ai_platform'); // Your database name

// Create connection using mysqli (MySQL Improved)
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check if connection was successful
if ($conn->connect_error) {
    // If connection fails, stop execution and show error
    die("Database Connection Failed: " . $conn->connect_error);
}

// Set character encoding to UTF-8 (supports special characters)
if (!$conn->set_charset("utf8mb4")) {
    die("Error loading character set utf8mb4: " . $conn->error);
}

// Optional: Display success message (remove in production)
// echo "Database connected successfully!";

/**
 * Function to safely close database connection
 * Call this at the end of your scripts
 */
function closeConnection() {
    global $conn;
    if ($conn) {
        $conn->close();
    }
}
?>
