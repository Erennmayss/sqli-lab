CREATE DATABASE IF NOT EXISTS sqli_lab
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE sqli_lab;

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    department VARCHAR(100) NOT NULL,
    gpa DECIMAL(4,2) NOT NULL DEFAULT 14.00
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL DEFAULT 10,
    sku VARCHAR(40) NOT NULL,
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

-- Table volontairement isolée et fictive pour démontrer l'authentification vulnérable
CREATE TABLE IF NOT EXISTS users_vuln (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password VARCHAR(120) NOT NULL,
    role VARCHAR(40) NOT NULL,
    email VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- Table sécurisée avec empreintes bcrypt (inaccessible au compte sqli_vuln)
CREATE TABLE IF NOT EXISTS users_secure (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(40) NOT NULL,
    email VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- Journal technique et historique des tests (inaccessible au compte sqli_vuln)
CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    scenario VARCHAR(40) NOT NULL,
    mode VARCHAR(20) NOT NULL,
    entry_point VARCHAR(100) NOT NULL,
    payload_preview VARCHAR(255) NOT NULL,
    http_status INT NOT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    vulnerable_exploited TINYINT(1) NOT NULL DEFAULT 0,
    duration_ms DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    summary VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Résultats des campagnes de tests de régression sécurité
CREATE TABLE IF NOT EXISTS test_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    run_group VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    test_name VARCHAR(120) NOT NULL,
    scenario VARCHAR(40) NOT NULL,
    mode VARCHAR(20) NOT NULL,
    passed TINYINT(1) NOT NULL,
    http_status INT NOT NULL,
    duration_ms DECIMAL(10,2) NOT NULL,
    details VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Progression des défis pédagogiques
CREATE TABLE IF NOT EXISTS challenge_progress (
    challenge_id VARCHAR(40) PRIMARY KEY,
    solved TINYINT(1) NOT NULL DEFAULT 0,
    attempts INT NOT NULL DEFAULT 0,
    solved_at DATETIME NULL
) ENGINE=InnoDB;

-- Jeu de données fictives initial
INSERT INTO categories (id, name, description) VALUES
(1, 'Matériel Sécurité', 'Stations de travail et clés matérielles de laboratoire'),
(2, 'Réseau & Audit', 'Équipements d''analyse et sondes réseau locales'),
(3, 'Périphériques', 'Accessoires de laboratoire et postes d''ingénierie');

INSERT INTO students (id, name, email, department, gpa) VALUES
(1, 'Ahmed Benali', 'ahmed@example.test', 'Cybersecurity', 16.40),
(2, 'Sara Mansouri', 'sara@example.test', 'Software Engineering', 17.20),
(3, 'Yacine Bouziane', 'yacine@example.test', 'Cybersecurity', 15.80),
(4, 'Lina Khelifi', 'lina@example.test', 'Network Security', 16.90),
(5, 'Mehdi Cherif', 'mehdi@example.test', 'Cloud & DevSecOps', 15.10);

INSERT INTO products (id, category_id, name, price, stock, sku) VALUES
(1, 1, 'Laptop Pro', 185000.00, 12, 'LAB-SEC-001'),
(2, 1, 'Clé FIDO2 Lab', 8500.00, 40, 'LAB-SEC-002'),
(3, 2, 'Sonde Réseau Tap', 42000.00, 8, 'LAB-NET-003'),
(4, 2, 'Pare-feu Éducatif', 96000.00, 5, 'LAB-NET-004'),
(5, 3, 'Clavier Mécanique', 14500.00, 22, 'LAB-PER-005'),
(6, 3, 'Souris Optique', 4800.00, 35, 'LAB-PER-006');

INSERT INTO users_vuln (id, username, password, role, email) VALUES
(1, 'admin', 'AdminLab2026!', 'lab_admin', 'admin@example.test'),
(2, 'sara', 'SaraLab2026!', 'student', 'sara@example.test'),
(3, 'guest', 'GuestLab2026!', 'observer', 'guest@example.test');

INSERT INTO users_secure (id, username, password_hash, role, email) VALUES
(1, 'admin', '$2y$10$hZ9RfxqtXjxFkmxE1rXpdexShVzpfsPSb5YEzuA6xZdnJUjZssSxS', 'lab_admin', 'admin@example.test'),
(2, 'sara', '$2y$10$kK87sJSIobndKuWUP478HOWNJNqNfc1kMNAMJIPo/dYEQlQif9eEG', 'student', 'sara@example.test'),
(3, 'guest', '$2y$10$9f87z.VL4LbSjhPNE8JTzuwvvD2avaMAFxMWaB5ccLVmJbeH8pSDK', 'observer', 'guest@example.test');
