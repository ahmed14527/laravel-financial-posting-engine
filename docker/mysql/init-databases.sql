CREATE DATABASE IF NOT EXISTS `financial_posting_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `financial_posting`.* TO 'financial'@'%';
GRANT ALL PRIVILEGES ON `financial_posting_testing`.* TO 'financial'@'%';
FLUSH PRIVILEGES;
