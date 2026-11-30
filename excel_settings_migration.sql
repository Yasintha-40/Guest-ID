CREATE TABLE IF NOT EXISTS excel_settings (
    setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
    file_path VARCHAR(1000) NOT NULL,
    sheet_name VARCHAR(31) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
