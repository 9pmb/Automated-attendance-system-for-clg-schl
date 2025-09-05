<?php
class Database {
    public $conn;
    private $servername = "localhost";
    private $username = "root";  // XAMPP default
    private $password = "";      // XAMPP default
    private $dbname = "attendance_db"; // your database name

    public function __construct() {
        try {
            $this->conn = new PDO(
                "mysql:host=$this->servername;dbname=$this->dbname",
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }
}
?>
