-- Connector / Dribbble database (v2: adds calls + verification-code expiry)
-- Import in phpMyAdmin (Import tab) or run: mysql -u root < sql/dribbble.sql
-- WARNING: this drops and recreates the tables (all data is removed).

CREATE DATABASE IF NOT EXISTS dribbble CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dribbble;

DROP TABLE IF EXISTS typing_status;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS call_signals;
DROP TABLE IF EXISTS call_participants;
DROP TABLE IF EXISTS calls;
DROP TABLE IF EXISTS letters;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  role              ENUM('child','sponsor') NOT NULL,
  full_name         VARCHAR(100) NOT NULL,
  username          VARCHAR(50)  NOT NULL UNIQUE,
  child_number      VARCHAR(20)  NULL UNIQUE,          -- children only, e.g. RW-388-001
  contact_info      VARCHAR(150) NULL,                 -- sponsors only: email OR phone (not unique)
  gender            ENUM('male','female') NOT NULL,
  dob               DATE NOT NULL,
  password          VARCHAR(255) NOT NULL,             -- password_hash()
  profile_image     VARCHAR(255) NULL,
  bio               VARCHAR(255) NULL,
  country           VARCHAR(60)  NULL,
  language          CHAR(2) NOT NULL DEFAULT 'en',     -- en | rw | fr
  verification_code VARCHAR(10)  NULL,
  code_expires      DATETIME NULL,                     -- code is valid for 10 minutes
  is_verified       TINYINT(1) NOT NULL DEFAULT 0,
  last_seen         DATETIME NULL,                     -- presence: updated while the person is using the site
  reset_code        VARCHAR(10) NULL,                  -- forgot-password code (sponsors)
  reset_expires     DATETIME NULL,
  reset_attempts    INT NOT NULL DEFAULT 0,            -- wrong tries; 5 wrong tries lock reset for 15 minutes
  locked_until      DATETIME NULL,
  created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_contact (contact_info),
  INDEX idx_role (role)
) ENGINE=InnoDB;

CREATE TABLE letters (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  sender_id       INT NOT NULL,
  receiver_id     INT NOT NULL,
  subject         VARCHAR(255) NOT NULL,
  message         TEXT NOT NULL,
  language        CHAR(2) NOT NULL DEFAULT 'en',
  attachment      VARCHAR(255) NULL,
  attachment_name VARCHAR(255) NULL,
  attachment_type VARCHAR(100) NULL,
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  read_at         DATETIME NULL,                       -- when the receiver opened the letter
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sender   FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_inbox (receiver_id, is_read),
  INDEX idx_sent (sender_id)
) ENGINE=InnoDB;

-- One row per call (audio or video, 1-to-1 or group)
CREATE TABLE calls (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  host_id    INT NOT NULL,
  type       ENUM('audio','video') NOT NULL,
  status     ENUM('active','ended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  answered_at DATETIME NULL,                           -- when a 2nd person joined: the call timer starts here
  ended_at   DATETIME NULL,
  CONSTRAINT fk_call_host FOREIGN KEY (host_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Everybody invited to a call: invited -> joined | declined | missed -> left
CREATE TABLE call_participants (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  call_id    INT NOT NULL,
  user_id    INT NOT NULL,
  status     ENUM('invited','joined','declined','missed','left') NOT NULL DEFAULT 'invited',
  join_seq   INT NOT NULL DEFAULT 0,                   -- order in which people joined (1 = host)
  invited_at DATETIME NOT NULL,
  last_seen  DATETIME NULL,                            -- heartbeat: tab closed => marked "left"
  missed_seen TINYINT(1) NOT NULL DEFAULT 0,           -- 0 = missed call the person has not looked at yet
  UNIQUE KEY uq_call_user (call_id, user_id),
  CONSTRAINT fk_cp_call FOREIGN KEY (call_id) REFERENCES calls(id) ON DELETE CASCADE,
  CONSTRAINT fk_cp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_cp_user (user_id, status)
) ENGINE=InnoDB;

-- WebRTC signalling messages (offer / answer / ICE candidates) between two participants
CREATE TABLE call_signals (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  call_id    INT NOT NULL,
  from_id    INT NOT NULL,
  to_id      INT NOT NULL,
  type       VARCHAR(20) NOT NULL,
  payload    MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_cs_call FOREIGN KEY (call_id) REFERENCES calls(id) ON DELETE CASCADE,
  INDEX idx_cs_to (call_id, to_id, id)
) ENGINE=InnoDB;

-- Live chat messages (text or voice). is_read/read_at = the other person has seen it.
CREATE TABLE messages (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  sender_id       INT NOT NULL,
  receiver_id     INT NOT NULL,
  body            TEXT NULL,
  attachment      VARCHAR(255) NULL,                   -- voice message file (uploads/chat/)
  attachment_type VARCHAR(100) NULL,
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  read_at         DATETIME NULL,
  created_at      DATETIME NOT NULL,
  CONSTRAINT fk_msg_sender   FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_msg_pair (sender_id, receiver_id, id),
  INDEX idx_msg_unread (receiver_id, is_read)
) ENGINE=InnoDB;

-- "typing..." / "recording voice message..." (valid for 6 seconds after the last update)
CREATE TABLE typing_status (
  user_id    INT NOT NULL,
  to_id      INT NOT NULL,
  state      ENUM('typing','recording') NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, to_id),
  CONSTRAINT fk_ty_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ty_to   FOREIGN KEY (to_id)   REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
