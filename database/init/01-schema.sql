CREATE TABLE IF NOT EXISTS students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    roll_no VARCHAR(30) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exam_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    exam_name VARCHAR(120) NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    status VARCHAR(30) NOT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attempt_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO students (roll_no, full_name) VALUES
    ('STU001', 'Asha Sharma'),
    ('STU002', 'Rahul Verma'),
    ('STU003', 'Priya Singh'),
    ('STU004', 'Arjun Patel'),
    ('STU005', 'Neha Gupta')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);
