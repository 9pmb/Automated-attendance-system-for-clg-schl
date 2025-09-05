📚 Automated Student Attendance System — Team Devox
🚀 Overview

The Automated Student Attendance System is a full-stack web-based solution designed to simplify and digitalize attendance management.
It provides two separate dashboards for Students and Faculty with role-based features, integrated support, and a modern UI powered by Three.js animations.

✨ Features
👨‍🏫 Faculty Dashboard

Login with username & password.

Mark or update attendance (only for today & last 3 days).

Assign notices/warnings to specific students.

Search students and view detailed records.

Create timetable entries (next 7 days only).

Track recent attendance history.

🎓 Student Dashboard

Login with roll number & password.

View course-wise and overall attendance %.

Access notices/warnings sent by faculty.

Check faculty details and timetable.

Submit support requests directly to team leader (via email).

🌌 Additional Highlights

3D Space-themed Login Page with Three.js animated stars & floating planet.

Static high-quality background after login for clean dashboard design.

Support ticket system → stored in database & emailed using PHPMailer.

Database auto-seeding → random course allotment for students/faculty.

🛠️ Tech Stack

Frontend: HTML, CSS, JavaScript, Three.js

Backend: PHP 8.2

Database: MySQL (via XAMPP / Apache)

Email Support: PHPMailer (SMTP with Gmail)

🗄️ Database Schema

Main tables:

students_details (student login & profiles)

faculty_details (faculty login & profiles)

course_details (course codes & titles)

session_details (year & term)

course_registration (student-course mapping)

course_allotment (faculty-course mapping)

attendance_details (attendance records)

notices (faculty → student notices)

timetable (classes scheduled by faculty)

support_tickets (student support requests)

📷 Screenshots

🌌 Login Page with 3D Background

🎓 Student Dashboard (attendance summary, notices, timetable)

👨‍🏫 Faculty Dashboard (attendance marking, search, timetable creation)

(Screenshots can be added later in /assets/screenshots)

🔧 Installation

Clone or download the project folder.

Place it inside your XAMPP htdocs directory.

Start Apache and MySQL from XAMPP.

Create a database named attendance_db.

Run createtable.php in your browser → it will create tables and insert sample data.

Open index.php in browser → start using the system.

🔐 Default Login Credentials
Students

Roll: 101 / Password: pass321

Roll: 102 / Password: pass321

(more sample students available in createtable.php)

Faculty

Username: F001 / Password: pass123

Username: F002 / Password: pass123

Username: F003 / Password: pass123

👥 Team

Team Devox

👨‍💻 Aditya Raj Jha (Team Leader & Design, Database, Testing, UI/UX,frontend-Backend Developer)



📩 Support

For any issues or improvements:

Open a GitHub issue

Or contact Team Leader: Aditya → adityarajjha816@gmail.com

⚡ “Built with ❤️ by Team Devox for Vadodara Hackathon 6.0”