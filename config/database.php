<?php
// config/database.php

class Database {
    private $host = 'localhost';
    private $db_name = 'vista_elect_db';
    private $username = 'root';
    private $password = '';
    public $conn;

    /**
     * Get database connection
     * @return mysqli|null
     */
    public function getConnection() {
        $this->conn = null;
        
        try {
            // Create connection with mysqli
            $this->conn = new mysqli($this->host, $this->username, $this->password, $this->db_name);
            
            // Check connection
            if ($this->conn->connect_error) {
                throw new Exception("Connection failed: " . $this->conn->connect_error);
            }
            
            // Set charset to utf8mb4
            $this->conn->set_charset("utf8mb4");
            
            // Error reporting for mysqli
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            // You can handle the error appropriately here
            die("Database connection error. Please check your configuration.");
        }
        
        return $this->conn;
    }
    
    /**
     * Test database connection
     * @return bool|string
     */
    public function testConnection() {
        try {
            $conn = $this->getConnection();
            if ($conn) {
                return true;
            }
            return "Could not connect to database";
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }
    
    /**
     * Close database connection
     */
    public function closeConnection() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}

// Optional: Create a simple function to get database connection
function getDbConnection() {
    $database = new Database();
    return $database->getConnection();
}
?>