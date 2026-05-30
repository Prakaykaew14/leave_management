CREATE DATABASE IF NOT EXISTS leave_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE leave_management;

CREATE TABLE campus_center (
  campus_center_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  location VARCHAR(255)
);

CREATE TABLE department (
  department_id INT AUTO_INCREMENT PRIMARY KEY,
  campus_center_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  type ENUM('department','branch') NOT NULL,
  FOREIGN KEY (campus_center_id) REFERENCES campus_center(campus_center_id)
);

CREATE TABLE personnel_type (
  personnel_type_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  description TEXT
);

CREATE TABLE user (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  campus_center_id INT NOT NULL,
  department_id INT NOT NULL,
  personnel_type_id INT NOT NULL,
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  position VARCHAR(150) NOT NULL,
  phone VARCHAR(20),
  email VARCHAR(150),
  signature_image TEXT,
  hire_date DATE,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  FOREIGN KEY (campus_center_id) REFERENCES campus_center(campus_center_id),
  FOREIGN KEY (department_id) REFERENCES department(department_id),
  FOREIGN KEY (personnel_type_id) REFERENCES personnel_type(personnel_type_id)
);

CREATE TABLE user_role (
  user_role_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  role ENUM('personnel','sub_admin','head_admin','dept_head','vice_dean','dean') NOT NULL,
  FOREIGN KEY (user_id) REFERENCES user(user_id)
);

CREATE TABLE leave_type (
  leave_type_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  code VARCHAR(20) NOT NULL UNIQUE,
  personnel_type_specific BOOLEAN NOT NULL DEFAULT FALSE,
  description TEXT
);

CREATE TABLE leave_quota (
  leave_quota_id INT AUTO_INCREMENT PRIMARY KEY,
  leave_type_id INT NOT NULL,
  personnel_type_id INT NOT NULL,
  max_days_per_cycle INT,
  max_times_per_cycle INT,
  cycle_unit ENUM('fiscal_year','half_fiscal_year') NOT NULL,
  carry_forward_allowed BOOLEAN NOT NULL DEFAULT FALSE,
  max_carry_forward_days INT,
  conditions TEXT,
  FOREIGN KEY (leave_type_id) REFERENCES leave_type(leave_type_id),
  FOREIGN KEY (personnel_type_id) REFERENCES personnel_type(personnel_type_id)
);

CREATE TABLE annual_holiday (
  annual_holiday_id INT AUTO_INCREMENT PRIMARY KEY,
  created_by INT NOT NULL,
  fiscal_year INT NOT NULL,
  holiday_date DATE NOT NULL,
  holiday_name VARCHAR(200) NOT NULL,
  FOREIGN KEY (created_by) REFERENCES user(user_id)
);

CREATE TABLE leave_balance (
  leave_balance_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  leave_type_id INT NOT NULL,
  fiscal_year INT NOT NULL,
  entitled_days INT NOT NULL DEFAULT 0,
  carry_forward_days INT NOT NULL DEFAULT 0,
  used_days INT NOT NULL DEFAULT 0,
  remaining_days INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user(user_id),
  FOREIGN KEY (leave_type_id) REFERENCES leave_type(leave_type_id)
);

CREATE TABLE leave_form_template (
  form_template_id INT AUTO_INCREMENT PRIMARY KEY,
  created_by INT NOT NULL,
  leave_type_id INT,
  name VARCHAR(200) NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES user(user_id),
  FOREIGN KEY (leave_type_id) REFERENCES leave_type(leave_type_id)
);

CREATE TABLE leave_request (
  leave_request_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  leave_type_id INT NOT NULL,
  submitted_date DATE NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  total_calendar_days INT NOT NULL,
  actual_leave_days INT NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('pending','approved_dept','approved_subadmin','approved_vice_dean','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user(user_id),
  FOREIGN KEY (leave_type_id) REFERENCES leave_type(leave_type_id)
);

CREATE TABLE leave_request_attachment (
  attachment_id INT AUTO_INCREMENT PRIMARY KEY,
  leave_request_id INT NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  file_type VARCHAR(50) NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (leave_request_id) REFERENCES leave_request(leave_request_id)
);

CREATE TABLE leave_cancellation (
  cancellation_id INT AUTO_INCREMENT PRIMARY KEY,
  leave_request_id INT NOT NULL,
  requested_by INT NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME,
  FOREIGN KEY (leave_request_id) REFERENCES leave_request(leave_request_id),
  FOREIGN KEY (requested_by) REFERENCES user(user_id)
);

CREATE TABLE approval_workflow (
  workflow_id INT AUTO_INCREMENT PRIMARY KEY,
  leave_request_id INT NOT NULL,
  approver_user_id INT NOT NULL,
  step_order INT NOT NULL,
  step_name VARCHAR(100) NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  signature_image TEXT,
  remark TEXT,
  actioned_at DATETIME,
  FOREIGN KEY (leave_request_id) REFERENCES leave_request(leave_request_id),
  FOREIGN KEY (approver_user_id) REFERENCES user(user_id)
);

CREATE TABLE late_record (
  late_record_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  record_date DATE NOT NULL,
  actual_check_in TIME NOT NULL,
  scheduled_check_in TIME NOT NULL,
  late_minutes INT NOT NULL,
  remark TEXT,
  FOREIGN KEY (user_id) REFERENCES user(user_id)
);

CREATE TABLE absent_record (
  absent_record_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  record_date DATE NOT NULL,
  absence_type ENUM('unauthorized','unauthorized_leave') NOT NULL,
  remark TEXT,
  is_approved BOOLEAN NOT NULL DEFAULT FALSE,
  FOREIGN KEY (user_id) REFERENCES user(user_id)
);

CREATE TABLE official_trip (
  official_trip_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  trip_date_start DATE NOT NULL,
  trip_date_end DATE NOT NULL,
  destination VARCHAR(255) NOT NULL,
  purpose TEXT NOT NULL,
  approved_by VARCHAR(200),
  actual_days INT NOT NULL,
  FOREIGN KEY (user_id) REFERENCES user(user_id)
);

-- Seed Data
INSERT INTO campus_center (name, location) VALUES
  ('ศูนย์นนทบุรี','นนทบุรี'),
  ('ศูนย์หันตรา','พระนครศรีอยุธยา'),
  ('ศูนย์วาสุกรี','พระนครศรีอยุธยา'),
  ('ศูนย์สุพรรณบุรี','สุพรรณบุรี');

INSERT INTO department (campus_center_id, name, type) VALUES
  (2,'สาขาวิชาเทคโนโลยีสารสนเทศ','branch'),
  (2,'สาขาวิชาบริหารธุรกิจ','branch'),
  (2,'หน่วยงานทรัพยากรบุคคล','department');

INSERT INTO personnel_type (name, description) VALUES
  ('ข้าราชการ','ข้าราชการพลเรือนในสถาบันอุดมศึกษา'),
  ('พนักงานมหาวิทยาลัย','พนักงานมหาวิทยาลัยสายวิชาการและสายสนับสนุน'),
  ('พนักงานราชการ','พนักงานราชการทั่วไป'),
  ('ลูกจ้างประจำ','ลูกจ้างประจำของมหาวิทยาลัย');

INSERT INTO leave_type (name, code, personnel_type_specific, description) VALUES
  ('ลาป่วย','SICK',FALSE,'ลาป่วยตามระเบียบ'),
  ('ลากิจส่วนตัว','PERSONAL',FALSE,'ลากิจส่วนตัว'),
  ('ลาพักผ่อน','VACATION',FALSE,'ลาพักผ่อนประจำปี'),
  ('ลาคลอดบุตร','MATERNITY',FALSE,'ลาคลอดบุตรไม่เกิน 90 วัน'),
  ('ลาอุปสมบท','ORDINATION',FALSE,'ลาอุปสมบทหรือประกอบพิธีฮัจย์'),
  ('ลาไปศึกษา/ดูงาน','STUDY',FALSE,'ลาไปศึกษา ฝึกอบรม ปฏิบัติการวิจัย หรือดูงาน'),
  ('ลาติดตามคู่สมรส','SPOUSE',TRUE,'เฉพาะข้าราชการ'),
  ('ลาไปปฏิบัติงานองค์การระหว่างประเทศ','INTL',TRUE,'เฉพาะข้าราชการ');

-- password = "password123"
INSERT INTO user (campus_center_id,department_id,personnel_type_id,username,password_hash,first_name,last_name,position,phone,email,hire_date) VALUES
  (2,1,2,'staff01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','สมชาย','ใจดี','อาจารย์','0812345678','somchai@rmutsb.ac.th','2020-01-01'),
  (2,3,2,'hradmin01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','วิไล','รักดี','เจ้าหน้าที่ HR','0823456789','wilai@rmutsb.ac.th','2018-06-01'),
  (2,1,1,'dept_head01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','ประเสริฐ','มั่นคง','หัวหน้าสาขาวิชา','0834567890','prasert@rmutsb.ac.th','2015-03-01'),
  (2,1,1,'dean01','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','อภิชาต','วงศ์ดี','คณบดี','0845678901','apichat@rmutsb.ac.th','2010-01-01');

INSERT INTO user_role (user_id, role) VALUES
  (1,'personnel'),
  (2,'sub_admin'),(2,'personnel'),
  (3,'dept_head'),(3,'personnel'),
  (4,'dean'),(4,'personnel');
