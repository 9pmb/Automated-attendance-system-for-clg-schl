<?php
// index.php - Unified Student & Faculty Dashboard (single file, polished)
// Requirements:
// - database.php (Database class returning PDO via new Database()->conn)
// - PHPMailer (optional for support email delivery; install via composer recommended)

session_start();
require_once __DIR__ . '/database.php';
$dbo = new Database();
$pdo = $dbo->conn;

// PHPMailer autoload (composer) or fallback
$support_status = '';
try {
    if (file_exists(__DIR__ . '/vendor/autoload.php')) {
        require_once __DIR__ . '/vendor/autoload.php';
    } elseif (file_exists(__DIR__ . '/phpmailer/src/Exception.php')) {
        require_once __DIR__ . '/phpmailer/src/Exception.php';
        require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
        require_once __DIR__ . '/phpmailer/src/SMTP.php';
    } else {
        // PHPMailer not installed — email will not be sent, ticket will still be saved
    }
} catch (Throwable $e) {
    // ignore
}

// ---------- SMTP settings - CHANGE THESE ----------
$SMTP_HOST = 'smtp.gmail.com';
$SMTP_PORT = 587;
$SMTP_SECURE = 'tls';
$SMTP_USER = 'yourgmail@gmail.com';        // <- replace with your Gmail
$SMTP_PASS = 'your_app_password_here';     // <- replace with App Password
// --------------------------------------------------

// Helpers
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now_date(){ return date('Y-m-d'); }
function redirect($u){ header("Location: $u"); exit; }

// Create missing helper tables if not exists
$pdo->exec("CREATE TABLE IF NOT EXISTS notices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT,
    faculty_id INT,
    message TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS timetable (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    session_id INT,
    class_date DATE,
    start_time TIME NULL,
    end_time TIME NULL,
    location VARCHAR(100) NULL
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    email VARCHAR(150),
    message TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Optional seeding (kept minimal)
function seed_if_empty($pdo){
    $c1 = $pdo->query("SELECT COUNT(*) FROM course_allotment")->fetchColumn();
    $c2 = $pdo->query("SELECT COUNT(*) FROM course_registration")->fetchColumn();
    if($c1==0){
        $courses = $pdo->query("SELECT id FROM course_details")->fetchAll(PDO::FETCH_COLUMN);
        $fac = $pdo->query("SELECT id FROM faculty_details")->fetchAll(PDO::FETCH_COLUMN);
        $sess = $pdo->query("SELECT id FROM session_details")->fetchAll(PDO::FETCH_COLUMN);
        if($courses && $fac && $sess){
            $ins = $pdo->prepare("INSERT INTO course_allotment (faculty_id, course_id, session_id) VALUES (?,?,?)");
            foreach($courses as $cid) $ins->execute([$fac[array_rand($fac)], $cid, $sess[array_rand($sess)]]);
        }
    }
    if($c2==0){
        $students = $pdo->query("SELECT id FROM students_details")->fetchAll(PDO::FETCH_COLUMN);
        $courses = $pdo->query("SELECT id FROM course_details")->fetchAll(PDO::FETCH_COLUMN);
        $sess = $pdo->query("SELECT id FROM session_details")->fetchAll(PDO::FETCH_COLUMN);
        if($students && $courses && $sess){
            $ins = $pdo->prepare("INSERT INTO course_registration (student_id, course_id, session_id) VALUES (?,?,?)");
            foreach($students as $sid){
                $take = array_rand(array_flip($courses), min( max(1, rand(1,3)), count($courses) ));
                $arr = (array)$take;
                foreach($arr as $cid){
                    try{ $ins->execute([$sid,$cid,$sess[array_rand($sess)]]); } catch(Exception $e){}
                }
            }
        }
    }
}
seed_if_empty($pdo);

// ---------- Authentication & Actions ----------
$flash = '';
$role = $_SESSION['role'] ?? null;
$welcome = $_SESSION['welcome'] ?? '';

// Logout
if(isset($_GET['logout'])){ session_destroy(); redirect('index.php'); }

// Student login
if(isset($_POST['student_login'])){
    $roll = trim($_POST['roll_no'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM students_details WHERE roll_no = ? AND password = ?");
    $stmt->execute([$roll,$pass]);
    if($u = $stmt->fetch(PDO::FETCH_ASSOC)){
        $_SESSION['role'] = 'student';
        $_SESSION['student'] = ['id'=>$u['id'],'name'=>$u['name'],'roll_no'=>$u['roll_no']];
        $_SESSION['welcome'] = 'Welcome dear student '. $u['name'];
        redirect('index.php');
    } else {
        $flash = 'Invalid student credentials';
    }
}

// Faculty login
if(isset($_POST['faculty_login'])){
    $uname = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM faculty_details WHERE user_name = ? AND password = ?");
    $stmt->execute([$uname,$pass]);
    if($f = $stmt->fetch(PDO::FETCH_ASSOC)){
        $_SESSION['role'] = 'faculty';
        $_SESSION['faculty'] = ['id'=>$f['id'],'name'=>$f['name'],'user_name'=>$f['user_name']];
        $_SESSION['welcome'] = 'Welcome respected faculty '. $f['name'];
        redirect('index.php');
    } else {
        $flash = 'Invalid faculty credentials';
    }
}

// Faculty: quick send notice (from search results)
if($role==='faculty' && isset($_POST['quick_send_notice'])){
    $stu = (int)($_POST['quick_student_id'] ?? 0);
    $msg = trim($_POST['quick_notice_msg'] ?? '');
    if($stu && $msg){
        $pdo->prepare("INSERT INTO notices (student_id, faculty_id, message) VALUES (?,?,?)")->execute([$stu, $_SESSION['faculty']['id'], $msg]);
        $flash = 'Notice sent.';
        redirect('index.php');
    } else {
        $flash = 'Select student and write message.';
    }
}

// Faculty: send notice (bulk form)
if($role==='faculty' && isset($_POST['send_notice'])){
    $student_id = (int)($_POST['notice_student_id'] ?? 0);
    $msg = trim($_POST['notice_message'] ?? '');
    if($student_id && $msg){
        $ins = $pdo->prepare("INSERT INTO notices (student_id, faculty_id, message) VALUES (?,?,?)");
        $ins->execute([$student_id, $_SESSION['faculty']['id'], $msg]);
        $flash = 'Notice sent to student.';
    } else $flash = 'Select student and write message.';
}

// Faculty: Save attendance (overwrite allowed) - allowed for today and last 3 days
if($role==='faculty' && isset($_POST['save_attendance'])){
    $faculty_id = $_SESSION['faculty']['id'];
    $course_id  = (int)($_POST['course_id'] ?? 0);
    $session_id = (int)($_POST['session_id'] ?? 0);
    $on_date    = $_POST['on_date'] ?? now_date();
    $presentIds = $_POST['present'] ?? [];
    $dt = strtotime($on_date); $today = strtotime(now_date());
    $diffDays = ($today - $dt)/86400;
    if($dt > $today) $flash='Cannot set attendance for future dates.';
    elseif($diffDays > 3) $flash='Can only change attendance up to last 3 days.';
    else {
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare("DELETE FROM attendance_details WHERE faculty_id=? AND course_id=? AND session_id=? AND on_date=?");
            $del->execute([$faculty_id,$course_id,$session_id,$on_date]);

            $roster = $pdo->prepare("SELECT s.id FROM course_registration r JOIN students_details s ON r.student_id=s.id WHERE r.course_id=? AND r.session_id=?");
            $roster->execute([$course_id,$session_id]);

            $ins = $pdo->prepare("INSERT INTO attendance_details (faculty_id, student_id, course_id, session_id, on_date, status) VALUES (?,?,?,?,?,?)");
            while($row = $roster->fetch(PDO::FETCH_ASSOC)){
                $sid = (int)$row['id'];
                $status = in_array($sid, $presentIds) ? 'Present' : 'Absent';
                $ins->execute([$faculty_id,$sid,$course_id,$session_id,$on_date,$status]);
            }
            $pdo->commit();
            $flash = 'Attendance saved for '.e($on_date);
        } catch (Throwable $e) {
            $pdo->rollBack();
            $flash = 'Failed to save attendance: '.$e->getMessage();
        }
    }
}

// Faculty: Change single attendance (faculty) - same date rules
if($role==='faculty' && isset($_POST['change_attendance'])){
    $student_id = (int)($_POST['chg_student_id'] ?? 0);
    $course_id  = (int)($_POST['chg_course_id'] ?? 0);
    $session_id = (int)($_POST['chg_session_id'] ?? 0);
    $on_date    = $_POST['chg_on_date'] ?? now_date();
    $new_status = $_POST['chg_status'] ?? 'Absent';
    $dt = strtotime($on_date); $today = strtotime(now_date()); $diffDays = ($today - $dt)/86400;
    if($dt > $today) $flash='Cannot change future attendance.';
    elseif($diffDays > 3) $flash='Can only change attendance up to last 3 days.';
    else {
        $del = $pdo->prepare("DELETE FROM attendance_details WHERE student_id=? AND course_id=? AND session_id=? AND on_date=?");
        $del->execute([$student_id,$course_id,$session_id,$on_date]);
        $ins = $pdo->prepare("INSERT INTO attendance_details (faculty_id, student_id, course_id, session_id, on_date, status) VALUES (?,?,?,?,?,?)");
        $ins->execute([$_SESSION['faculty']['id'],$student_id,$course_id,$session_id,$on_date,$new_status]);
        $flash='Attendance updated.';
    }
    redirect('index.php?course_id='.$course_id.'&session_id='.$session_id);
}

// Faculty: Add timetable (next 7 days only)
if($role==='faculty' && isset($_POST['add_timetable'])){
    $course_id = (int)($_POST['tt_course_id'] ?? 0);
    $session_id = (int)($_POST['tt_session_id'] ?? 0);
    $class_date = $_POST['tt_date'] ?? '';
    $start = $_POST['tt_start'] ?? null;
    $end = $_POST['tt_end'] ?? null;
    $loc = trim($_POST['tt_location'] ?? '');
    if(!$course_id || !$session_id || !$class_date) $flash='Please fill course, session and date for timetable.';
    else{
        $d = strtotime($class_date); $today = strtotime(now_date());
        if($d < $today || $d > strtotime('+7 days',$today)) $flash='Timetable allowed for next 7 days only.';
        else{
            $ins = $pdo->prepare("INSERT INTO timetable (course_id, session_id, class_date, start_time, end_time, location) VALUES (?,?,?,?,?,?)");
            $ins->execute([$course_id,$session_id,$class_date,$start,$end,$loc]);
            $flash='Timetable entry added.';
        }
    }
}

// Support modal: save ticket and send via PHPMailer if available
if(isset($_POST['send_support'])){
    $sname = trim($_POST['support_name'] ?? '');
    $semail = trim($_POST['support_email'] ?? '');
    $smsg = trim($_POST['support_message'] ?? '');
    if(!$sname || !$semail || !$smsg){
        $support_status = 'Please fill all fields.';
    } elseif(!filter_var($semail, FILTER_VALIDATE_EMAIL)){
        $support_status = 'Please enter a valid email.';
    } else {
        // Save ticket
        $ins = $pdo->prepare("INSERT INTO support_tickets (name, email, message) VALUES (?,?,?)");
        $ins->execute([$sname,$semail,$smsg]);

        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')){
            try {
                $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = $SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = $SMTP_USER;
                $mail->Password = $SMTP_PASS;
                $mail->SMTPSecure = $SMTP_SECURE;
                $mail->Port = $SMTP_PORT;
                $mail->setFrom($SMTP_USER, 'AttendanceApp Support');
                $mail->addAddress('Adityarajjha816@gmail.com'); // receiver
                $mail->addReplyTo($semail, $sname);
                $mail->isHTML(true);
                $mail->Subject = "Support Request from $sname";
                $mail->Body = "<b>From:</b> ".e($sname)." (".e($semail).")<br><br><b>Message:</b><br>".nl2br(e($smsg));
                $mail->send();
                $support_status = "Support request sent. We'll contact you soon.";
            } catch (Exception $ex) {
                $support_status = "Failed sending email: " . $mail->ErrorInfo;
            }
        } else {
            $support_status = "Support ticket saved. PHPMailer not configured; email not sent.";
        }
    }
}

// ---------- Data for Views (student/faculty) ----------
$studentCourses = [];
$studentNotices = [];
$studentTimetable = [];
if(isset($_SESSION['role']) && $_SESSION['role']==='student'){
    $sid = $_SESSION['student']['id'];
    $stmt = $pdo->prepare("SELECT c.id as course_id, c.code, c.title, f.name as faculty_name,
        COALESCE(SUM(CASE WHEN a.status='Present' THEN 1 ELSE 0 END),0) AS presents,
        COALESCE(COUNT(a.on_date),0) AS total_classes
        FROM course_registration r
        JOIN course_details c ON r.course_id=c.id
        LEFT JOIN course_allotment ca ON ca.course_id=c.id AND ca.session_id=r.session_id
        LEFT JOIN faculty_details f ON ca.faculty_id=f.id
        LEFT JOIN attendance_details a ON a.course_id=r.course_id AND a.student_id=r.student_id AND a.session_id=r.session_id
        WHERE r.student_id=?
        GROUP BY c.id,c.code,c.title,f.name");
    $stmt->execute([$sid]);
    $studentCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $n = $pdo->prepare("SELECT n.*, fd.name as from_faculty FROM notices n LEFT JOIN faculty_details fd ON n.faculty_id=fd.id WHERE n.student_id=? ORDER BY n.created_at DESC");
    $n->execute([$sid]);
    $studentNotices = $n->fetchAll(PDO::FETCH_ASSOC);

    $tt = $pdo->prepare("SELECT t.*, c.code, c.title FROM timetable t JOIN course_details c ON t.course_id=c.id WHERE t.class_date BETWEEN ? AND ? ORDER BY t.class_date, t.start_time");
    $tt->execute([now_date(), date('Y-m-d', strtotime('+7 days'))]);
    $studentTimetable = $tt->fetchAll(PDO::FETCH_ASSOC);
}

// Faculty data
$facultyCourses = [];
$recentAttendance = [];
$sessions = $pdo->query("SELECT * FROM session_details ORDER BY year DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
if(isset($_SESSION['role']) && $_SESSION['role']==='faculty'){
    $fid = $_SESSION['faculty']['id'];
    $stmt = $pdo->prepare("SELECT c.id as course_id, c.code, c.title, s.id as session_id, s.year, s.term
        FROM course_allotment ca JOIN course_details c ON ca.course_id=c.id JOIN session_details s ON ca.session_id=s.id
        WHERE ca.faculty_id=? ORDER BY c.code");
    $stmt->execute([$fid]);
    $facultyCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $ra = $pdo->prepare("SELECT a.on_date, c.code, c.title, COUNT(*) as total_marked, SUM(CASE WHEN a.status='Present' THEN 1 ELSE 0 END) as presents
        FROM attendance_details a JOIN course_details c ON a.course_id=c.id
        WHERE a.faculty_id=? GROUP BY a.on_date, a.course_id ORDER BY a.on_date DESC LIMIT 10");
    $ra->execute([$fid]);
    $recentAttendance = $ra->fetchAll(PDO::FETCH_ASSOC);
}

// Search student (faculty)
$searchResults = [];
if(isset($_SESSION['role']) && $_SESSION['role']==='faculty' && isset($_GET['search_student'])){
    $q = '%'.trim($_GET['q']).'%';
    $s = $pdo->prepare("SELECT id, roll_no, name FROM students_details WHERE roll_no LIKE ? OR name LIKE ? LIMIT 50");
    $s->execute([$q,$q]); $searchResults = $s->fetchAll(PDO::FETCH_ASSOC);
}

// Roster load (faculty)
$activeRoster = [];
$activeCourseId = (int)($_GET['course_id'] ?? 0);
$activeSessionId = (int)($_GET['session_id'] ?? 0);
if(isset($_SESSION['role']) && $_SESSION['role']==='faculty' && $activeCourseId && $activeSessionId){
    $r = $pdo->prepare("SELECT s.id as student_id, s.roll_no, s.name,
        (SELECT COUNT(*) FROM notices n WHERE n.student_id=s.id AND n.faculty_id=?) as notice_count,
        (SELECT status FROM attendance_details ad WHERE ad.student_id=s.id AND ad.course_id=? AND ad.session_id=? AND ad.on_date=?) as today_status
        FROM course_registration cr JOIN students_details s ON cr.student_id=s.id
        WHERE cr.course_id=? AND cr.session_id=? ORDER BY s.roll_no");
    $r->execute([$_SESSION['faculty']['id'], $activeCourseId, $activeSessionId, now_date(), $activeCourseId, $activeSessionId]);
    $activeRoster = $r->fetchAll(PDO::FETCH_ASSOC);
}

// ---------- HTML / UI ----------
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>AttendanceApp — Team Devox</title>

<!-- Three.js CDN -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r152/three.min.js"></script>

<!-- Styles -->
<style>
:root{
  --bg:#000;
  --card:rgba(10,14,20,0.7);
  --muted:#94a3b8;
  --accent:#6366f1;
  --accent2:#22c55e;
  --danger:#ef4444;
  --text:#e6eef8;
  --glass: rgba(255,255,255,0.05);
}
*{box-sizing:border-box}
body,html{height:100%;margin:0;font-family:Inter,system-ui,Segoe UI,Roboto,Arial;background:var(--bg);color:var(--text);overflow:hidden}
#three-canvas{position:fixed;inset:0;width:100%;height:100%;z-index:1}
.static-bg{position:fixed;inset:0;background:black;z-index:1}
.static-stars{position:absolute;inset:0;background:
    radial-gradient(1px 1px at 20% 30%, rgba(255,255,255,0.9), rgba(255,255,255,0)),
    radial-gradient(1px 1px at 60% 20%, rgba(255,255,255,0.7), rgba(255,255,255,0)),
    radial-gradient(1px 1px at 80% 70%, rgba(255,255,255,0.6), rgba(255,255,255,0));
  background-size: 40px 40px, 60px 60px, 100px 100px;
  animation: twinkle 3s infinite alternate;
  opacity:0.9;
}
@keyframes twinkle{from{opacity:0.8}to{opacity:1}}

.overlay{position:fixed;inset:0;background:linear-gradient(180deg, rgba(0,0,0,0.35), rgba(0,0,0,0.6));z-index:2}
.container{max-width:1200px;margin:0 auto;padding:20px;position:relative;z-index:3;height:100vh;overflow:auto}

/* Top bar */
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.brand{display:flex;align-items:center;gap:12px}
.logo{width:44px;height:44px;border-radius:10px;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-weight:700}
.title{font-weight:700}
.top-actions{display:flex;gap:10px;align-items:center}

/* Cards & layout */
.card{background:var(--card);border-radius:12px;padding:14px;border:1px solid rgba(255,255,255,0.03);backdrop-filter: blur(6px)}
.grid{display:grid;gap:14px}
.grid-2{grid-template-columns:repeat(2,1fr)}
.grid-3{grid-template-columns:repeat(3,1fr)}
@media(max-width:900px){.grid-2,.grid-3{grid-template-columns:1fr}}

/* Forms & tables */
input,select,textarea,button{font-family:inherit}
input,select,textarea{width:100%;padding:10px;border-radius:8px;border:1px solid rgba(255,255,255,0.04);background:transparent;color:var(--text)}
button{cursor:pointer;border:0;border-radius:8px;padding:10px 12px}
.btn{background:var(--accent);color:white}
.btn.secondary{background:transparent;border:1px solid rgba(255,255,255,0.06);color:var(--text)}
.btn.warn{background:var(--accent2);color:#05220b}
.btn.danger{background:var(--danger);color:white}

/* login card */
#login-wrapper{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);width:420px;max-width:94%;z-index:4}
.login-card{padding:18px;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,0.6);background:linear-gradient(180deg, rgba(255,255,255,0.02), rgba(255,255,255,0.01))}
.role-choice{display:flex;gap:10px;margin-bottom:12px}
.role-choice button{flex:1;padding:12px;border-radius:8px;border:1px solid rgba(255,255,255,0.03);background:transparent;color:var(--text)}
.role-choice button.active{background:linear-gradient(90deg,#1f2a66,#135b3b);border:1px solid rgba(255,255,255,0.06)}

/* table */
.table{width:100%;border-collapse:collapse;margin-top:12px}
.table th{background:rgba(255,255,255,0.02);padding:10px;text-align:left}
.table td{padding:10px;border-top:1px solid rgba(255,255,255,0.03)}

/* chips / badges */
.chip{display:inline-block;padding:8px 10px;border-radius:999px;background:rgba(255,255,255,0.03);font-size:13px}
.badge{padding:6px 8px;border-radius:6px;font-weight:700}
.badge.green{background:linear-gradient(90deg,#064e3b,#10b981);color:white}
.badge.orange{background:linear-gradient(90deg,#78350f,#f59e0b);color:white}
.badge.red{background:linear-gradient(90deg,#7f1d1d,#ef4444);color:white}

/* footer */
.footer{margin-top:18px;text-align:center;color:var(--muted);font-size:13px;}

/* modal */
.modal{position:fixed;inset:0;display:none;justify-content:center;align-items:center;z-index:50;background:rgba(0,0,0,0.6)}
.modal .modal-card{width:540px;max-width:96%}
.hide{display:none!important}
</style>
</head>
<body>

<!-- Three.js animated canvas (login) -->
<canvas id="three-canvas" style="z-index:1;position:fixed;inset:0;"></canvas>

<!-- static background for dashboards -->
<div id="static-bg" class="static-bg" style="display:none;z-index:1;">
  <div class="static-stars"></div>
</div>
<div id="overlay" class="overlay" style="display:none;"></div>

<!-- main container -->
<div class="container" id="app-content" style="z-index:3;">

  <!-- top bar -->
  <div class="topbar">
    <div class="brand">
      <div class="logo">DV</div>
      <div>
        <div class="title">AttendanceApp</div>
        <div class="small">Team Devox — Student & Faculty Portal</div>
      </div>
    </div>

    <div class="top-actions">
      <?php if($role): ?>
        <div class="chip"><?= e($welcome) ?></div>
        <a class="btn secondary" href="index.php?logout=1" style="text-decoration:none">Logout</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if($flash): ?>
    <div class="card" style="margin-bottom:12px;color:#ffd"> <?= e($flash) ?> </div>
  <?php endif; ?>

  <!-- LOGIN VIEW -->
  <?php if(!$role): ?>
    <div id="login-wrapper">
      <div class="login-card card">
        <h3 style="margin:0 0 8px 0">Login</h3>

        <div class="role-choice" role="tablist">
          <button id="choose-student" class="active" onclick="chooseRole('student')">Student</button>
          <button id="choose-faculty" onclick="chooseRole('faculty')">Faculty</button>
        </div>

        <div id="student-form">
          <form method="post">
            <label class="small">Roll Number</label>
            <input name="roll_no" placeholder="e.g. 101" required>
            <label class="small">Password</label>
            <input name="password" type="password" required>
            <div style="display:flex;justify-content:flex-end;margin-top:10px">
              <button class="btn" name="student_login" type="submit">Login as Student</button>
            </div>
          </form>
        </div>

        <div id="faculty-form" style="display:none">
          <form method="post">
            <label class="small">Username</label>
            <input name="username" placeholder="e.g. F001" required>
            <label class="small">Password</label>
            <input name="password" type="password" required>
            <div style="display:flex;justify-content:flex-end;margin-top:10px">
              <button class="btn" name="faculty_login" type="submit">Login as Faculty</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- STUDENT DASHBOARD -->
  <?php if($role==='student'): ?>
    <div class="grid grid-2">
      <div class="card">
        <h4>Profile</h4>
        <div class="small">Name</div>
        <div style="font-weight:700"><?= e($_SESSION['student']['name']) ?></div>
        <div class="small" style="margin-top:6px">Roll No</div>
        <div><?= e($_SESSION['student']['roll_no']) ?></div>
      </div>

      <div class="card">
        <h4>Attendance Summary</h4>
        <?php
          $totalCourses = count($studentCourses);
          $totalPresent=0; $totalClasses=0;
          foreach($studentCourses as $ct){ $totalPresent += (int)$ct['presents']; $totalClasses += (int)$ct['total_classes']; }
          $overall = $totalClasses ? round(($totalPresent/$totalClasses)*100,2) : 0;
          $badgeClass = $overall >= 75 ? 'green' : ($overall >=50 ? 'orange' : 'red');
        ?>
        <div class="small">Courses Enrolled</div><div style="font-weight:700"><?= $totalCourses ?></div>
        <div class="small" style="margin-top:6px">Overall Attendance</div>
        <div class="badge <?= $badgeClass ?>"><?= $overall ?>%</div>
        <div class="small" style="margin-top:6px">Notices</div><div style="font-weight:700"><?= count($studentNotices) ?></div>
      </div>
    </div>

    <div style="margin-top:12px" class="card">
      <h4>Your Courses & Attendance</h4>
      <table class="table">
        <thead><tr><th>Course</th><th>Faculty</th><th>Presents</th><th>Total</th><th>%</th></tr></thead>
        <tbody>
        <?php foreach($studentCourses as $sc): $pct = $sc['total_classes'] ? round(($sc['presents']/$sc['total_classes'])*100,2):0; ?>
          <tr>
            <td><?= e($sc['code'].' — '.$sc['title']) ?></td>
            <td><?= e($sc['faculty_name'] ?: 'N/A') ?></td>
            <td><?= (int)$sc['presents'] ?></td>
            <td><?= (int)$sc['total_classes'] ?></td>
            <td><?= $pct ?>%</td>
          </tr>
        <?php endforeach; ?>
        <?php if(empty($studentCourses)): ?><tr><td colspan="5" class="small">No registered courses yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <div style="margin-top:12px" class="grid grid-2">
      <div class="card">
        <h4>Upcoming (next 7 days)</h4>
        <?php if($studentTimetable): foreach($studentTimetable as $tt): ?>
          <div style="margin-bottom:8px">
            <div class="small"><?= e($tt['class_date']) ?> • <?= e($tt['start_time']?:'') ?> <?= e($tt['end_time']?'- '.$tt['end_time']:'') ?></div>
            <div style="font-weight:700"><?= e($tt['code'].' — '.$tt['title']) ?></div>
            <div class="small"><?= e($tt['room']) ?></div>
          </div>
        <?php endforeach; else: ?>
          <div class="small">No timetable entries for next 7 days.</div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h4>Notices</h4>
        <?php if($studentNotices): foreach($studentNotices as $n): ?>
          <div style="margin-bottom:10px;padding:10px;background:rgba(255,255,255,0.02);border-radius:8px">
            <div class="small">From: <?= e($n['from_faculty'] ?: 'Faculty') ?> • <?= e($n['created_at']) ?></div>
            <div style="margin-top:6px"><?= e($n['message']) ?></div>
          </div>
        <?php endforeach; else: ?>
          <div class="small">No notices.</div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- FACULTY DASHBOARD -->
  <?php if($role==='faculty'): ?>
    <div class="grid grid-3">
      <div class="card">
        <h4>Profile</h4>
        <div class="small">Name</div>
        <div style="font-weight:700"><?= e($_SESSION['faculty']['name']) ?></div>
        <div class="small" style="margin-top:6px">Username</div>
        <div><?= e($_SESSION['faculty']['user_name']) ?></div>
      </div>

      <div class="card">
        <h4>Your Courses</h4>
        <?php if($facultyCourses): foreach($facultyCourses as $fc): ?>
          <div style="margin-bottom:6px"><b><?= e($fc['code']) ?></b> — <?= e($fc['title']) ?><div class="small">Session: <?= e($fc['year'].' '.$fc['term']) ?></div></div>
        <?php endforeach; else: ?><div class="small">No allotments.</div><?php endif; ?>
      </div>

      <div class="card">
        <h4>Recent Attendance</h4>
        <?php if($recentAttendance): foreach($recentAttendance as $ra): ?>
          <div class="small" style="margin-bottom:8px"><b><?= e($ra['on_date']) ?></b> — <?= e($ra['code']) ?> • <?= (int)$ra['presents'] ?>/<?= (int)$ra['total_marked'] ?></div>
        <?php endforeach; else: ?><div class="small">No attendance yet.</div><?php endif; ?>
      </div>
    </div>

    <div class="card" style="margin-top:12px">
      <h4>Manage Attendance & Notices</h4>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
        <form method="get" style="display:flex;gap:8px;align-items:center">
          <select name="course_id" required>
            <option value="">Select course</option>
            <?php foreach($facultyCourses as $c): ?><option value="<?= (int)$c['course_id'] ?>" <?= $activeCourseId===(int)$c['course_id']? 'selected':'' ?>><?= e($c['code'].' — '.$c['title']) ?></option><?php endforeach; ?>
          </select>
          <select name="session_id" required>
            <option value="">Select session</option>
            <?php foreach($sessions as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $activeSessionId===(int)$s['id']? 'selected':'' ?>><?= e($s['year'].' — '.$s['term']) ?></option><?php endforeach; ?>
          </select>
          <button class="btn" type="submit">Load Roster</button>
        </form>

        <form method="get" style="display:flex;gap:8px">
          <input name="q" placeholder="Search student by roll or name">
          <button class="btn secondary" name="search_student">Search</button>
        </form>
      </div>

      <?php if($searchResults): ?>
        <div style="margin-bottom:12px"><h4>Search Results</h4>
          <table class="table"><thead><tr><th>Roll</th><th>Name</th><th>Notices</th><th>Action</th></tr></thead><tbody>
          <?php foreach($searchResults as $sr): $nc = $pdo->prepare('SELECT COUNT(*) FROM notices WHERE student_id=?'); $nc->execute([$sr['id']]); $cnt=$nc->fetchColumn(); ?>
            <tr>
              <td><?= e($sr['roll_no']) ?></td>
              <td><?= e($sr['name']) ?></td>
              <td><?= (int)$cnt ?></td>
              <td>
                <form method="post" style="display:flex;gap:6px;align-items:center">
                  <input type="hidden" name="quick_student_id" value="<?= (int)$sr['id'] ?>">
                  <input name="quick_notice_msg" placeholder="Short warning..." style="min-width:160px">
                  <button class="btn" name="quick_send_notice" type="submit">Send</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?></tbody></table>
        </div>
      <?php endif; ?>

      <?php if($activeRoster): ?>
        <h4>Class Roster (Editable for today & last 3 days)</h4>
        <form method="post">
          <input type="hidden" name="course_id" value="<?= $activeCourseId ?>">
          <input type="hidden" name="session_id" value="<?= $activeSessionId ?>">
          <div style="display:flex;gap:8px;margin-bottom:8px;align-items:end">
            <div>
              <label class="small">Date</label>
              <input type="date" name="on_date" value="<?= now_date() ?>">
            </div>
            <div style="align-self:flex-end">
              <button class="btn" type="submit" name="save_attendance">Save Attendance (overwrite)</button>
            </div>
          </div>

          <table class="table"><thead><tr><th>#</th><th>Roll</th><th>Name</th><th>Present</th><th>Notices</th><th>Change</th></tr></thead><tbody>
            <?php $i=1; foreach($activeRoster as $row): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= e($row['roll_no']) ?></td>
              <td><?= e($row['name']) ?></td>
              <td><input type="checkbox" name="present[]" value="<?= (int)$row['student_id'] ?>" <?= ($row['today_status']=='Present')?'checked':'' ?>></td>
              <td><?= (int)$row['notice_count'] ?></td>
              <td>
                <form method="post" style="display:flex;gap:6px;align-items:center">
                  <input type="hidden" name="chg_student_id" value="<?= (int)$row['student_id'] ?>">
                  <input type="hidden" name="chg_course_id" value="<?= $activeCourseId ?>">
                  <input type="hidden" name="chg_session_id" value="<?= $activeSessionId ?>">
                  <input type="date" name="chg_on_date" value="<?= now_date() ?>">
                  <select name="chg_status"><option>Present</option><option>Absent</option></select>
                  <button class="btn secondary" name="change_attendance" type="submit">Change</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?></tbody></table>
        </form>
      <?php else: ?>
        <div class="small">Select a course & session to load roster and manage attendance.</div>
      <?php endif; ?>

      <div style="margin-top:14px">
        <h4>Add Timetable (for next 7 days)</h4>
        <form method="post" style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;align-items:end">
          <select name="tt_course_id" required><option value="">Course</option><?php foreach($facultyCourses as $c): ?><option value="<?= (int)$c['course_id'] ?>"><?= e($c['code']) ?></option><?php endforeach; ?></select>
          <select name="tt_session_id" required><option value="">Session</option><?php foreach($sessions as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['year'].' '.$s['term']) ?></option><?php endforeach; ?></select>
          <input type="date" name="tt_date" value="<?= now_date() ?>">
          <input type="time" name="tt_start" placeholder="Start">
          <input type="time" name="tt_end" placeholder="End">
          <input name="tt_location" placeholder="Location (optional)">
          <div style="grid-column:1/-1;display:flex;justify-content:flex-end"><button class="btn" name="add_timetable">Add Timetable</button></div>
        </form>
      </div>

    </div>
  <?php endif; ?>

  <div class="footer">
    This system is created by <strong>Team Devox</strong>. For support contact leader: <strong id="open-support" style="cursor:pointer;color:#fff">Aditya</strong>.
  </div>
</div>

<!-- Support Modal -->
<div id="support-modal" class="modal">
  <div class="modal-card card">
    <h3>Contact Aditya (Support)</h3>
    <?php if($support_status): ?><div style="padding:8px;background:rgba(255,255,255,0.02);border-radius:8px;margin-bottom:8px"><?= e($support_status) ?></div><?php endif; ?>
    <form method="post">
      <label class="small">Your Name</label>
      <input name="support_name" required>
      <label class="small">Your Email</label>
      <input name="support_email" type="email" required>
      <label class="small">Describe the problem</label>
      <textarea name="support_message" rows="5" required></textarea>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px">
        <button type="button" class="btn secondary" onclick="closeSupport()">Close</button>
        <button class="btn" name="send_support" type="submit">Send</button>
      </div>
    </form>
  </div>
</div>

<!-- Scripts -->
<script>
// UI: role selection
function chooseRole(r){
  document.getElementById('choose-student').classList.toggle('active', r==='student');
  document.getElementById('choose-faculty').classList.toggle('active', r==='faculty');
  document.getElementById('student-form').style.display = (r==='student') ? 'block':'none';
  document.getElementById('faculty-form').style.display = (r==='faculty') ? 'block':'none';
}
document.getElementById('open-support').addEventListener('click', function(){ document.getElementById('support-modal').style.display='flex'; });
function closeSupport(){ document.getElementById('support-modal').style.display='none'; }

// Handle display of login animation vs static background depending on auth
(function(){
  var userLoggedIn = <?= isset($_SESSION['role']) ? 'true' : 'false' ?>;
  var canvas = document.getElementById('three-canvas');
  var staticBg = document.getElementById('static-bg');
  var overlay = document.getElementById('overlay');
  var loginWrapper = document.getElementById('login-wrapper');

  if(userLoggedIn){
    // Show static background
    canvas.style.display = 'none';
    staticBg.style.display = 'block';
    overlay.style.display = 'block';
    if(loginWrapper) loginWrapper.style.display='none';
    return;
  } else {
    // Keep canvas visible and hide static bg
    canvas.style.display = 'block';
    staticBg.style.display = 'none';
    overlay.style.display = 'none';
  }

  // THREE.JS: starfield + rotating planet
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(60, window.innerWidth/window.innerHeight, 0.1, 2000);
  camera.position.z = 40;

  const renderer = new THREE.WebGLRenderer({ canvas: canvas, antialias: true, alpha: true });
  renderer.setSize(window.innerWidth, window.innerHeight);
  renderer.setPixelRatio(window.devicePixelRatio ? window.devicePixelRatio : 1);

  // starfield geometry
  function createStars(count, spread){
    const geom = new THREE.BufferGeometry();
    const positions = new Float32Array(count * 3);
    for(let i=0;i<count;i++){
      positions[i*3] = (Math.random()-0.5) * spread;
      positions[i*3+1] = (Math.random()-0.5) * spread * 0.6;
      positions[i*3+2] = -Math.random() * spread;
    }
    geom.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    const mat = new THREE.PointsMaterial({ size: 0.6, color: 0xffffff, transparent:true, opacity:0.9 });
    const points = new THREE.Points(geom, mat);
    scene.add(points);
    return points;
  }

  const stars = createStars(8000, 1200);

  // planet
  const planetGeo = new THREE.SphereGeometry(6.5, 64, 64);
  const planetMat = new THREE.MeshStandardMaterial({ color:0x3344aa, roughness:0.8, metalness:0.1, emissive:0x082a4a, emissiveIntensity:0.25 });
  const planet = new THREE.Mesh(planetGeo, planetMat);
  planet.position.set(-18, 8, -60);
  scene.add(planet);

  // clouds
  const cloudGeo = new THREE.SphereGeometry(6.7, 64, 64);
  const cloudMat = new THREE.MeshStandardMaterial({ color:0xffffff, transparent:true, opacity:0.02, depthWrite:false });
  const clouds = new THREE.Mesh(cloudGeo, cloudMat);
  clouds.position.copy(planet.position);
  scene.add(clouds);

  // lights
  const hemi = new THREE.HemisphereLight(0xffffff, 0x444444, 0.7);
  scene.add(hemi);
  const dir = new THREE.DirectionalLight(0xffffff, 0.6);
  dir.position.set(10,20,10);
  scene.add(dir);

  // subtle parallax with mouse
  let mouseX = 0, mouseY = 0;
  document.addEventListener('mousemove', (e) => {
    mouseX = (e.clientX / window.innerWidth) * 2 - 1;
    mouseY = (e.clientY / window.innerHeight) * 2 - 1;
  });

  function animate(){
    requestAnimationFrame(animate);
    stars.rotation.y += 0.0006;
    planet.rotation.y += 0.0013;
    clouds.rotation.y += 0.0016;
    planet.position.x += (mouseX*6 - planet.position.x) * 0.02;
    planet.position.y += (mouseY*4 - planet.position.y) * 0.02;
    clouds.position.copy(planet.position);
    renderer.render(scene, camera);
  }
  animate();

  window.addEventListener('resize', () => {
    camera.aspect = window.innerWidth/window.innerHeight;
    camera.updateProjectionMatrix();
    renderer.setSize(window.innerWidth, window.innerHeight);
  });
})();
</script>
</body>
</html>
