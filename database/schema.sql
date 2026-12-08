CREATE DATABASE IF NOT EXISTS thyagaguru
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE thyagaguru;

CREATE TABLE IF NOT EXISTS registrations (
  id CHAR(36) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(254) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS video_requests (
  id CHAR(36) NOT NULL PRIMARY KEY,
  registration_id CHAR(36) NOT NULL,
  reference_code CHAR(36) NOT NULL,
  visitor_name VARCHAR(100) NOT NULL,
  previous_gift VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_video_requests_registration
    FOREIGN KEY (registration_id) REFERENCES registrations(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
