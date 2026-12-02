CREATE DATABASE IF NOT EXISTS attendance_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE attendance_app;

-- 1. Lecturers Table
CREATE TABLE qrc_lecturers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Semesters Table (e.g., "Ganjil 2026/2027", "Genap 2026/2027")
CREATE TABLE qrc_semesters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lecturer_id INT NOT NULL,
    semester_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lecturer_id) REFERENCES qrc_lecturers(id) ON DELETE CASCADE,
    UNIQUE KEY unique_lecturer_semester (lecturer_id, semester_name)
);

-- 3. Courses Table (Belongs to a Semester)
CREATE TABLE qrc_courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    semester_id INT NOT NULL,
    course_code VARCHAR(30) NOT NULL,
    course_name VARCHAR(150) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (semester_id) REFERENCES qrc_semesters(id) ON DELETE CASCADE,
    UNIQUE KEY unique_semester_course (semester_id, course_code)
);

-- 4. Class Groups Table (Belongs to a Course, e.g., PTIK-A, PTIK-B)
CREATE TABLE qrc_class_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    group_name VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES qrc_courses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_course_group (course_id, group_name)
);

-- 5. Weekly Sessions Table (Belongs to a Class Group, Week 1-16)
CREATE TABLE qrc_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_group_id INT NOT NULL,
    week TINYINT NOT NULL CHECK (week BETWEEN 1 AND 16),
    course_topic VARCHAR(255) NOT NULL,
    session_token VARCHAR(64) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_group_id) REFERENCES qrc_class_groups(id) ON DELETE CASCADE,
    UNIQUE KEY unique_group_week (class_group_id, week)
);

-- 6. Students Master Table
CREATE TABLE qrc_students (
    student_id VARCHAR(50) PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    signature_data MEDIUMTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 7. Student Devices Table (Supports multiple devices per Student ID)
CREATE TABLE qrc_student_devices (
    device_token VARCHAR(64) PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL,
    user_agent VARCHAR(255) NULL,
    last_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES qrc_students(student_id) ON DELETE CASCADE
);

-- 8. Attendance Records Table
CREATE TABLE qrc_attendances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    student_id VARCHAR(50) NOT NULL,
    device_token VARCHAR(64) NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES qrc_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES qrc_students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (device_token) REFERENCES qrc_student_devices(device_token),
    UNIQUE KEY unique_student_session (session_id, student_id)
);

-- Seed Default Lecturer (Username: admin / Password: password123)
INSERT INTO qrc_lecturers (username, password_hash, full_name) 
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Dr. Budi Santoso, M.Kom.');