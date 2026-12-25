-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 24, 2026 at 10:01 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `campus_consultation_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `instructor_id` int(11) NOT NULL,
  `availability_id` int(11) NOT NULL,
  `purpose` text NOT NULL,
  `status` enum('pending','approved','declined','cancelled') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `cancelled_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`id`, `student_id`, `instructor_id`, `availability_id`, `purpose`, `status`, `created_at`, `cancelled_at`) VALUES
(1, 2, 3, 1, 'Sample consultation purpose', 'approved', '2026-11-16 01:42:55', NULL),
(2, 2, 3, 2, 'Sample consultation purpose', 'approved', '2026-11-29 15:06:40', NULL),
(3, 2, 3, 3, 'Sample consultation purpose', 'approved', '2026-11-29 16:11:12', NULL),
(4, 2, 5, 4, 'Sample consultation purpose', 'approved', '2026-11-29 16:49:54', NULL),
(5, 2, 5, 5, 'Sample consultation purpose', 'cancelled', '2026-11-29 17:02:22', NULL),
(6, 8, 3, 6, 'Sample consultation purpose', 'cancelled', '2026-12-08 09:56:48', NULL),
(7, 8, 3, 6, 'Sample consultation purpose', 'approved', '2026-12-08 10:43:14', NULL),
(8, 9, 5, 4, 'Sample consultation purpose', 'cancelled', '2026-12-13 12:17:41', '2026-12-13 20:19:50'),
(9, 9, 5, 4, 'Sample consultation purpose', 'cancelled', '2026-12-13 12:20:25', '2026-12-13 20:24:11'),
(10, 8, 3, 8, 'Sample consultation purpose', 'approved', '2026-12-13 12:35:46', NULL),
(11, 8, 3, 9, 'Sample consultation purpose', 'approved', '2026-12-13 13:28:01', NULL),
(12, 8, 3, 10, 'Sample consultation purpose', 'approved', '2026-12-15 15:07:03', NULL),
(13, 8, 3, 11, 'Sample consultation purpose', 'approved', '2026-12-15 15:22:40', NULL),
(14, 8, 5, 5, 'Sample consultation purpose', 'cancelled', '2026-12-15 15:41:57', '2026-12-15 23:42:05'),
(15, 8, 3, 12, 'Sample consultation purpose', 'declined', '2026-12-15 16:28:07', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `availability`
--

CREATE TABLE `availability` (
  `id` int(11) NOT NULL,
  `instructor_id` int(11) NOT NULL,
  `available_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `capacity` int(11) NOT NULL DEFAULT 1,
  `status` enum('available','unavailable') DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `availability`
--

INSERT INTO `availability` (`id`, `instructor_id`, `available_date`, `start_time`, `end_time`, `capacity`, `status`, `created_at`) VALUES
(1, 3, '2026-11-18', '09:00:00', '10:00:00', 5, 'available', '2026-11-16 01:35:30'),
(2, 3, '2026-11-30', '13:00:00', '14:00:00', 5, 'available', '2026-11-29 15:04:14'),
(3, 3, '2026-12-01', '01:00:00', '02:30:00', 10, 'available', '2026-11-29 16:10:27'),
(4, 5, '2026-12-25', '11:30:00', '13:30:00', 33, 'available', '2026-11-29 16:49:10'),
(5, 5, '2027-10-12', '12:30:00', '15:30:00', 5, 'available', '2026-11-29 16:57:38'),
(6, 3, '2026-12-12', '10:30:00', '13:30:00', 20, 'available', '2026-12-07 10:49:24'),
(7, 3, '2026-12-17', '00:12:00', '12:12:00', 5, 'available', '2026-12-13 12:14:18'),
(8, 3, '2026-12-25', '10:10:00', '14:30:00', 5, 'available', '2026-12-13 12:23:13'),
(9, 3, '2026-12-23', '10:30:00', '14:30:00', 1, 'available', '2026-12-13 13:24:41'),
(10, 3, '2026-12-26', '10:20:00', '13:30:00', 5, 'available', '2026-12-15 15:06:19'),
(11, 3, '2026-12-28', '12:00:00', '14:00:00', 5, 'available', '2026-12-15 15:21:11'),
(12, 3, '2026-12-27', '08:00:00', '10:30:00', 1, 'available', '2026-12-15 16:26:47');

-- --------------------------------------------------------

--
-- Table structure for table `consultation_queue`
--

CREATE TABLE `consultation_queue` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `queue_number` int(11) NOT NULL,
  `status` enum('waiting','in_consultation','completed','cancelled') DEFAULT 'waiting',
  `attendance` enum('present','absent','not_recorded') NOT NULL DEFAULT 'not_recorded',
  `outcome_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultation_queue`
--

INSERT INTO `consultation_queue` (`id`, `appointment_id`, `queue_number`, `status`, `attendance`, `outcome_note`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 'completed', 'not_recorded', NULL, '2026-11-16 02:14:04', '2026-11-16 02:14:10'),
(2, 2, 1, 'completed', 'not_recorded', NULL, '2026-11-29 15:12:07', '2026-11-29 15:14:56'),
(3, 3, 1, 'completed', 'not_recorded', NULL, '2026-11-29 16:14:27', '2026-11-29 16:20:39'),
(4, 4, 1, 'completed', 'not_recorded', NULL, '2026-11-29 16:52:14', '2026-11-29 16:54:34'),
(5, 7, 1, 'completed', 'present', 'Sample consultation completed', '2026-12-08 10:43:52', '2026-12-08 10:44:14'),
(6, 10, 1, 'completed', 'present', 'Sample consultation completed', '2026-12-13 12:36:28', '2026-12-13 12:36:42'),
(7, 11, 1, 'completed', 'absent', 'Sample consultation completed', '2026-12-13 13:39:26', '2026-12-13 13:39:41'),
(8, 12, 1, 'completed', 'present', 'Sample consultation completed', '2026-12-15 15:09:02', '2026-12-15 15:09:58'),
(9, 13, 1, 'completed', 'present', 'Sample consultation completed', '2026-12-15 15:23:25', '2026-12-15 15:34:00');

-- --------------------------------------------------------

--
-- Table structure for table `consultation_queue_status_history`
--

CREATE TABLE `consultation_queue_status_history` (
  `id` int(11) NOT NULL,
  `queue_id` int(11) NOT NULL,
  `old_status` enum('waiting','in_consultation','completed','cancelled') DEFAULT NULL,
  `new_status` enum('waiting','in_consultation','completed','cancelled') NOT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultation_queue_status_history`
--

INSERT INTO `consultation_queue_status_history` (`id`, `queue_id`, `old_status`, `new_status`, `changed_by`, `changed_at`) VALUES
(1, 6, NULL, 'waiting', 3, '2026-12-13 20:36:28'),
(2, 6, 'waiting', 'completed', 3, '2026-12-13 20:36:42'),
(3, 7, NULL, 'waiting', 3, '2026-12-13 21:39:26'),
(4, 7, 'waiting', 'completed', 3, '2026-12-13 21:39:41'),
(5, 9, 'waiting', 'in_consultation', 3, '2026-12-15 23:30:34'),
(6, 9, 'in_consultation', 'completed', 3, '2026-12-15 23:34:00');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `consultation_start_time` time NOT NULL DEFAULT '08:00:00',
  `consultation_end_time` time NOT NULL DEFAULT '17:00:00',
  `max_active_bookings_per_student` int(10) UNSIGNED NOT NULL DEFAULT 3,
  `cancellation_limit_hours` int(10) UNSIGNED NOT NULL DEFAULT 24,
  `instructor_approval_required` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `consultation_start_time`, `consultation_end_time`, `max_active_bookings_per_student`, `cancellation_limit_hours`, `instructor_approval_required`, `updated_by`, `updated_at`) VALUES
(1, '08:00:00', '22:00:00', 10, 0, 1, 1, '2026-12-15 15:04:19');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','instructor','admin') NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password`, `role`, `status`, `created_at`) VALUES
(1, 'Demo Administrator', 'admin_demo', 'admin_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'admin', 'active', '2026-12-01 09:00:00'),
(2, 'Demo Student One', 'student_demo', 'student_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'student', 'active', '2026-12-01 09:00:00'),
(3, 'Demo Instructor One', 'instructor_demo', 'instructor_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'instructor', 'active', '2026-12-01 09:00:00'),
(4, 'Demo Instructor Two', 'instructor2_demo', 'instructor2_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'instructor', 'active', '2026-12-01 09:00:00'),
(5, 'Demo Instructor Three', 'instructor3_demo', 'instructor3_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'instructor', 'active', '2026-12-01 09:00:00'),
(6, 'Demo Student Two', 'student2_demo', 'student2_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'student', 'active', '2026-12-01 09:00:00'),
(7, 'Demo Administrator Two', 'admin2_demo', 'admin2_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'admin', 'active', '2026-12-01 09:00:00'),
(8, 'Demo Student Three', 'student3_demo', 'student3_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'student', 'active', '2026-12-01 09:00:00'),
(9, 'Demo Student Four', 'student4_demo', 'student4_demo@campus.test', '$2y$12$SG9uPpPRIrixhkTCWVLvm.Ee.jN8k9Xtic/SdLSRPrIiga0p2zYHu', 'student', 'active', '2026-12-01 09:00:00');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `instructor_id` (`instructor_id`),
  ADD KEY `availability_id` (`availability_id`);

--
-- Indexes for table `availability`
--
ALTER TABLE `availability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_availability_instructor` (`instructor_id`);

--
-- Indexes for table `consultation_queue`
--
ALTER TABLE `consultation_queue`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `appointment_id` (`appointment_id`);

--
-- Indexes for table `consultation_queue_status_history`
--
ALTER TABLE `consultation_queue_status_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_queue_history_queue_id` (`queue_id`),
  ADD KEY `idx_queue_history_changed_at` (`changed_at`),
  ADD KEY `fk_queue_history_user` (`changed_by`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `availability`
--
ALTER TABLE `availability`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `consultation_queue`
--
ALTER TABLE `consultation_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `consultation_queue_status_history`
--
ALTER TABLE `consultation_queue_status_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`availability_id`) REFERENCES `availability` (`id`);

--
-- Constraints for table `availability`
--
ALTER TABLE `availability`
  ADD CONSTRAINT `fk_availability_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `consultation_queue`
--
ALTER TABLE `consultation_queue`
  ADD CONSTRAINT `consultation_queue_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `consultation_queue_status_history`
--
ALTER TABLE `consultation_queue_status_history`
  ADD CONSTRAINT `fk_queue_history_queue` FOREIGN KEY (`queue_id`) REFERENCES `consultation_queue` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_queue_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
