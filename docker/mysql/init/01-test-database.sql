-- Doctrine appends "_test" to the database name in the test environment (config/packages/doctrine.yaml).
-- Create that database up front and let the application user manage it.
CREATE DATABASE IF NOT EXISTS stagepass_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON stagepass_test.* TO 'stagepass'@'%';
FLUSH PRIVILEGES;
