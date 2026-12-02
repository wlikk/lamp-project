CREATE TABLE IF NOT EXISTS web_sessions (
    session_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    payload BLOB NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX web_sessions_expires_at (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pdf_documents (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    session_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    filename VARCHAR(255) NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX pdf_documents_session_date (session_key, created_at),
    CONSTRAINT pdf_documents_session_fk FOREIGN KEY (session_key)
        REFERENCES web_sessions (session_key) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
