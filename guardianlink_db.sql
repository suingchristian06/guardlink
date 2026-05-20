

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";




CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `time_in` time DEFAULT NULL,
  `time_out` time DEFAULT NULL,
  `status` varchar(20) DEFAULT 'Present' CHECK (`status` in ('Present','Absent','Late','Excused')),
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `attendance` (`id`, `student_id`, `attendance_date`, `time_in`, `time_out`, `status`, `remarks`, `created_at`) VALUES
(1, 3, '2026-03-29', '12:29:44', '12:30:00', 'Present', NULL, '2026-03-29 04:29:44'),
(2, 3, '2026-04-02', '10:34:42', '10:34:48', 'Present', NULL, '2026-04-02 02:34:42');



CREATE TABLE `deleted_students` (
  `id` int(11) NOT NULL,
  `original_id` int(11) NOT NULL,
  `lrn` varchar(12) NOT NULL,
  `name` varchar(100) NOT NULL,
  `year_level` varchar(10) NOT NULL,
  `section` varchar(50) NOT NULL,
  `guardian_name` varchar(100) DEFAULT NULL,
  `contact_number` varchar(15) DEFAULT NULL,
  `rfid_uid` varchar(50) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_by` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `deleted_students` (`id`, `original_id`, `lrn`, `name`, `year_level`, `section`, `guardian_name`, `contact_number`, `rfid_uid`, `photo`, `created_at`, `deleted_at`, `deleted_by`) VALUES
(1, 2, '123456789014', 'Test Student Three', 'Grade 11', 'STEM-A', 'Test Guardian Three', '09123456791', 'TESTUID003', NULL, '2026-03-29 04:25:18', '2026-03-29 04:32:51', 'guard1');



CREATE TABLE `rfid_registration_log` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `rfid_uid` varchar(50) NOT NULL,
  `registered_by` varchar(100) DEFAULT NULL,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `lrn` varchar(12) NOT NULL,
  `name` varchar(100) NOT NULL,
  `year_level` varchar(10) NOT NULL CHECK (`year_level` in ('Grade 11','Grade 12')),
  `section` varchar(50) NOT NULL,
  `guardian_name` varchar(100) DEFAULT NULL,
  `contact_number` varchar(15) DEFAULT NULL,
  `rfid_uid` varchar(50) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `students` (`id`, `lrn`, `name`, `year_level`, `section`, `guardian_name`, `contact_number`, `rfid_uid`, `photo`, `created_at`, `updated_at`) VALUES
(1, '123456789012', 'Test Student One', 'Grade 11', 'STEM-A', 'Test Guardian', '09123456789', 'TESTUID001', NULL, '2026-03-29 04:21:19', '2026-03-29 04:21:19'),
(3, '106076120897', 'Christian Suing', 'Grade 12', 'TVL - A', 'Celeste Suing', '09915422380', '1244313362', 'student_20260329_062933_c3d49030899d.jpg', '2026-03-29 04:29:33', '2026-03-29 04:29:33');



CREATE TABLE `system_settings` (
  `key` varchar(80) NOT NULL,
  `value` varchar(500) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



INSERT INTO `system_settings` (`key`, `value`, `updated_at`) VALUES
('academic_year', '2025-2026', '2026-03-29 05:03:55'),
('late_cutoff', '07:30', '2026-03-29 05:03:55'),
('school_name', 'ACNHS-SHS', '2026-03-29 05:03:55'),
('semaphore_api_key', '02c263b606f8d9a665787772d7b8265a', '2026-03-29 05:15:22'),
('semaphore_sender', 'GuardianLink', '2026-03-29 05:03:55'),
('sms_timein_msg', 'GuardianLink: {name} has safely entered {school} at {time}.', '2026-03-29 05:03:55'),
('sms_timeout_msg', 'GuardianLink: {name} has exited {school} at {time}.', '2026-03-29 05:03:55');



CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` varchar(20) DEFAULT 'staff' CHECK (`role` in ('admin','staff','teacher')),
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `users` (`id`, `username`, `password`, `email`, `full_name`, `role`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'admin', '$2y$10$zRi0E2/Tx2bU1UYO.41kQO6Mb6Glfi5R2VaiRvzrrD4Imj8EfV8QO', 'admin@guardianlink.local', 'System Administrator', 'admin', 1, '2026-03-07 06:39:39', '2026-03-29 01:16:44'),
(2, 'guard', '$2y$10$XQcuSBaxQP9s.seecpNRo.r/Imu/Wt4M97EpW/P7MdWt0zt9hp/we', 'christiangrenin@gmail.com', 'guard1', 'staff', 1, '2026-03-29 01:40:48', '2026-03-29 01:40:48');


ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attendance` (`student_id`,`attendance_date`),
  ADD KEY `idx_student_id` (`student_id`),
  ADD KEY `idx_attendance_date` (`attendance_date`);


ALTER TABLE `deleted_students`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_year_level` (`year_level`),
  ADD KEY `idx_lrn` (`lrn`),
  ADD KEY `idx_deleted_at` (`deleted_at`);


ALTER TABLE `rfid_registration_log`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `rfid_uid` (`rfid_uid`),
  ADD KEY `idx_student_id` (`student_id`),
  ADD KEY `idx_rfid_uid` (`rfid_uid`);


ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `lrn` (`lrn`),
  ADD UNIQUE KEY `rfid_uid` (`rfid_uid`),
  ADD KEY `idx_lrn` (`lrn`),
  ADD KEY `idx_rfid_uid` (`rfid_uid`),
  ADD KEY `idx_year_level` (`year_level`);


ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`key`);


ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`);


ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;


ALTER TABLE `deleted_students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;


ALTER TABLE `rfid_registration_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;


ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;


ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;


ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;


ALTER TABLE `rfid_registration_log`
  ADD CONSTRAINT `rfid_registration_log_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;
COMMIT;

