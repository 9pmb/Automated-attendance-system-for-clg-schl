<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once "database.php";
$dbo = new Database();
$pdo = $dbo->conn;

try {
    $tables = [
        "attendance_details",
        "course_allotment",
        "course_registration",
        "timetable",
        "session_details",
        "faculty_details",
        "course_details",
        "students_details"
    ];
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS $t");
    }

    // Students
    $pdo->exec("
    CREATE TABLE students_details (
        id INT AUTO_INCREMENT PRIMARY KEY,
        roll_no VARCHAR(20) UNIQUE,
        name VARCHAR(50),
        password VARCHAR(50)
    )");

    // Courses
    $pdo->exec("
    CREATE TABLE course_details (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(20) UNIQUE,
        title VARCHAR(100),
        credit INT
    )");

    // Faculty
    $pdo->exec("
    CREATE TABLE faculty_details (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_name VARCHAR(20) UNIQUE,
        name VARCHAR(100),
        password VARCHAR(50)
    )");

    // Sessions
    $pdo->exec("
    CREATE TABLE session_details (
        id INT AUTO_INCREMENT PRIMARY KEY,
        year INT,
        term VARCHAR(50),
        UNIQUE (year, term)
    )");

    // Course registration
    $pdo->exec("
    CREATE TABLE course_registration (
        student_id INT,
        course_id INT,
        session_id INT,
        PRIMARY KEY (student_id, course_id, session_id)
    )");

    // Course allotment
    $pdo->exec("
    CREATE TABLE course_allotment (
        faculty_id INT,
        course_id INT,
        session_id INT,
        PRIMARY KEY (faculty_id, course_id, session_id)
    )");

    // Attendance
    $pdo->exec("
    CREATE TABLE attendance_details (
        faculty_id INT,
        student_id INT,
        course_id INT,
        session_id INT,
        on_date DATE,
        status VARCHAR(10),
        PRIMARY KEY (faculty_id, student_id, course_id, session_id, on_date)
    )");

    // Timetable
    $pdo->exec("
    CREATE TABLE timetable (
        id INT AUTO_INCREMENT PRIMARY KEY,
        course_id INT,
        faculty_id INT,
        session_id INT,
        class_date DATE,
        start_time TIME,
        end_time TIME,
        room VARCHAR(50),
        FOREIGN KEY (course_id) REFERENCES course_details(id),
        FOREIGN KEY (faculty_id) REFERENCES faculty_details(id),
        FOREIGN KEY (session_id) REFERENCES session_details(id)
    )");

    // Insert sample students
    $students = [
        ['101','Anish Singh','pass321'],
        ['102','Rahul Sharma','pass321'],
        ['103','Priya Mehta','pass321'],
        ['104','Kavya Iyer','pass321'],
        ['105','Arjun Verma','pass321'],
        ['106','Sneha Kapoor','pass321'],
        ['107','Mohit Yadav','pass321'],
        ['108','Neha Choudhary','pass321'],
        ['109','Rohan Malhotra','pass321'],
        ['110','Pooja Nair','pass321']
    ];
    $stmt = $pdo->prepare("INSERT INTO students_details (roll_no, name, password) VALUES (?, ?, ?)");
    foreach ($students as $s) { $stmt->execute($s); }

    // Insert sample courses
    $courses = [
        ['CSE101','Computer Science Fundamentals',4],
        ['MAT201','Discrete Mathematics',3],
        ['PHY105','Physics Basics',3]
    ];
    $stmt = $pdo->prepare("INSERT INTO course_details (code, title, credit) VALUES (?, ?, ?)");
    foreach ($courses as $c) { $stmt->execute($c); }

    // Insert sample faculty
    $faculty = [
        ['F001','Dr. Verma','pass123'],
        ['F002','Prof. Ramesh','pass123'],
        ['F003','Dr. Gupta','pass123']
    ];
    $stmt = $pdo->prepare("INSERT INTO faculty_details (user_name, name, password) VALUES (?, ?, ?)");
    foreach ($faculty as $f) { $stmt->execute($f); }

    // Insert sample sessions
    $sessions = [
        [2025,'Semester 1'],
        [2025,'Semester 2']
    ];
    $stmt = $pdo->prepare("INSERT INTO session_details (year, term) VALUES (?, ?)");
    foreach ($sessions as $s) { $stmt->execute($s); }

    // Sample course allotments (faculty to courses)
    $pdo->exec("INSERT INTO course_allotment (faculty_id, course_id, session_id) VALUES (1, 1, 1)");
    $pdo->exec("INSERT INTO course_allotment (faculty_id, course_id, session_id) VALUES (2, 2, 1)");
    $pdo->exec("INSERT INTO course_allotment (faculty_id, course_id, session_id) VALUES (3, 3, 1)");

    // Sample course registrations (students to courses)
    for ($i=1; $i<=10; $i++) {
        $pdo->exec("INSERT INTO course_registration (student_id, course_id, session_id) VALUES ($i, 1, 1)");
        $pdo->exec("INSERT INTO course_registration (student_id, course_id, session_id) VALUES ($i, 2, 1)");
        $pdo->exec("INSERT INTO course_registration (student_id, course_id, session_id) VALUES ($i, 3, 1)");
    }

    // Sample timetable (next 7 days)
    $today = new DateTime();
    for ($d=0; $d<7; $d++) {
        $date = $today->modify("+1 day")->format("Y-m-d");
        $pdo->exec("INSERT INTO timetable (course_id, faculty_id, session_id, class_date, start_time, end_time, room) 
                    VALUES (1, 1, 1, '$date', '09:00:00', '10:00:00', 'Room A')");
        $pdo->exec("INSERT INTO timetable (course_id, faculty_id, session_id, class_date, start_time, end_time, room) 
                    VALUES (2, 2, 1, '$date', '10:15:00', '11:15:00', 'Room B')");
        $pdo->exec("INSERT INTO timetable (course_id, faculty_id, session_id, class_date, start_time, end_time, room) 
                    VALUES (3, 3, 1, '$date', '11:30:00', '12:30:00', 'Room C')");
    }

    echo "✅ Database recreated and sample data inserted successfully.";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Error: " . $e->getMessage();
}
?>
