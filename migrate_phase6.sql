USE `hr_soft`;

CREATE TABLE IF NOT EXISTS request_fields (
  id INT AUTO_INCREMENT PRIMARY KEY,
  request_id INT NOT NULL,
  field_key VARCHAR(100) NOT NULL,
  value TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rf_req FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  INDEX idx_req_field (request_id, field_key)
);
