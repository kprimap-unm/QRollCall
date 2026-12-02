-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 02, 2026 at 07:49 PM
-- Server version: 11.8.9-MariaDB-log
-- PHP Version: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u249480458_risetmr`
--

-- --------------------------------------------------------

--
-- Table structure for table `qrc_attendances`
--

CREATE TABLE `qrc_attendances` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `device_token` varchar(64) NOT NULL,
  `recorded_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_class_groups`
--

CREATE TABLE `qrc_class_groups` (
  `id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `group_name` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


--
-- Table structure for table `qrc_courses`
--

CREATE TABLE `qrc_courses` (
  `id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `course_code` varchar(30) NOT NULL,
  `course_name` varchar(150) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_lecturers`
--

CREATE TABLE `qrc_lecturers` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_lecturer_class_groups`
--

CREATE TABLE `qrc_lecturer_class_groups` (
  `id` int(11) NOT NULL,
  `lecturer_id` int(11) NOT NULL,
  `class_group_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

--
-- Table structure for table `qrc_semesters`
--

CREATE TABLE `qrc_semesters` (
  `id` int(11) NOT NULL,
  `lecturer_id` int(11) NOT NULL,
  `semester_name` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_sessions`
--

CREATE TABLE `qrc_sessions` (
  `id` int(11) NOT NULL,
  `class_group_id` int(11) NOT NULL,
  `week` tinyint(4) NOT NULL CHECK (`week` between 1 and 16),
  `course_topic` varchar(255) NOT NULL,
  `session_token` varchar(64) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_students`
--

CREATE TABLE `qrc_students` (
  `student_id` varchar(50) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `signature_data` mediumtext NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Table structure for table `qrc_student_devices`
--

CREATE TABLE `qrc_student_devices` (
  `device_token` varchar(64) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `last_seen` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for table `qrc_attendances`
--
ALTER TABLE `qrc_attendances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_session` (`session_id`,`student_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `device_token` (`device_token`);

--
-- Indexes for table `qrc_class_groups`
--
ALTER TABLE `qrc_class_groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_course_group` (`course_id`,`group_name`),
  ADD UNIQUE KEY `uq_course_group_name` (`course_id`,`group_name`);

--
-- Indexes for table `qrc_courses`
--
ALTER TABLE `qrc_courses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_semester_course` (`semester_id`,`course_code`),
  ADD UNIQUE KEY `uq_semester_course_code` (`semester_id`,`course_code`);

--
-- Indexes for table `qrc_lecturers`
--
ALTER TABLE `qrc_lecturers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `qrc_lecturer_class_groups`
--
ALTER TABLE `qrc_lecturer_class_groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_lecturer_cg` (`lecturer_id`,`class_group_id`),
  ADD KEY `fk_lcg_cg` (`class_group_id`);

--
-- Indexes for table `qrc_semesters`
--
ALTER TABLE `qrc_semesters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_lecturer_semester` (`lecturer_id`,`semester_name`),
  ADD UNIQUE KEY `uq_semester_name` (`semester_name`);

--
-- Indexes for table `qrc_sessions`
--
ALTER TABLE `qrc_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `session_token` (`session_token`),
  ADD UNIQUE KEY `unique_group_week` (`class_group_id`,`week`);

--
-- Indexes for table `qrc_students`
--
ALTER TABLE `qrc_students`
  ADD PRIMARY KEY (`student_id`);

--
-- Indexes for table `qrc_student_devices`
--
ALTER TABLE `qrc_student_devices`
  ADD PRIMARY KEY (`device_token`),
  ADD KEY `student_id` (`student_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `qrc_attendances`
--
ALTER TABLE `qrc_attendances`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `qrc_class_groups`
--
ALTER TABLE `qrc_class_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `qrc_courses`
--
ALTER TABLE `qrc_courses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `qrc_lecturers`
--
ALTER TABLE `qrc_lecturers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `qrc_lecturer_class_groups`
--
ALTER TABLE `qrc_lecturer_class_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `qrc_semesters`
--
ALTER TABLE `qrc_semesters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `qrc_sessions`
--
ALTER TABLE `qrc_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `qrc_attendances`
--
ALTER TABLE `qrc_attendances`
  ADD CONSTRAINT `qrc_attendances_ibfk_1` FOREIGN KEY (`session_id`) REFERENCES `qrc_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `qrc_attendances_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `qrc_students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `qrc_attendances_ibfk_3` FOREIGN KEY (`device_token`) REFERENCES `qrc_student_devices` (`device_token`);

--
-- Constraints for table `qrc_class_groups`
--
ALTER TABLE `qrc_class_groups`
  ADD CONSTRAINT `qrc_class_groups_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `qrc_courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qrc_courses`
--
ALTER TABLE `qrc_courses`
  ADD CONSTRAINT `qrc_courses_ibfk_1` FOREIGN KEY (`semester_id`) REFERENCES `qrc_semesters` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qrc_lecturer_class_groups`
--
ALTER TABLE `qrc_lecturer_class_groups`
  ADD CONSTRAINT `fk_lcg_cg` FOREIGN KEY (`class_group_id`) REFERENCES `qrc_class_groups` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_lcg_lecturer` FOREIGN KEY (`lecturer_id`) REFERENCES `qrc_lecturers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qrc_semesters`
--
ALTER TABLE `qrc_semesters`
  ADD CONSTRAINT `qrc_semesters_ibfk_1` FOREIGN KEY (`lecturer_id`) REFERENCES `qrc_lecturers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qrc_sessions`
--
ALTER TABLE `qrc_sessions`
  ADD CONSTRAINT `qrc_sessions_ibfk_1` FOREIGN KEY (`class_group_id`) REFERENCES `qrc_class_groups` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `qrc_student_devices`
--
ALTER TABLE `qrc_student_devices`
  ADD CONSTRAINT `qrc_student_devices_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `qrc_students` (`student_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
