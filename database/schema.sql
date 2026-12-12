-- Avasa Estates — Production MySQL / MariaDB Schema
-- Import this file via phpMyAdmin or MySQL CLI, then set DB_DRIVER = 'mysql' in config/config.php

CREATE DATABASE IF NOT EXISTS avasa_estates
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE avasa_estates;

CREATE TABLE IF NOT EXISTS partners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role ENUM('Builder', 'Broker') NOT NULL,
  agency_name VARCHAR(160) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  email VARCHAR(180) NOT NULL UNIQUE,
  phone VARCHAR(40) NOT NULL,
  rera_id VARCHAR(80) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  rating DECIMAL(2,1) NOT NULL DEFAULT 4.8,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS properties (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  partner_id INT UNSIGNED NOT NULL,
  title VARCHAR(220) NOT NULL,
  intent ENUM('Sale', 'Rent', 'New Launch') NOT NULL,
  type ENUM('Apartment', 'Villa', 'Penthouse', 'Commercial') NOT NULL,
  city VARCHAR(80) NOT NULL,
  locality VARCHAR(140) NOT NULL,
  price_lakhs DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  price_monthly INT UNSIGNED NOT NULL DEFAULT 0,
  area INT UNSIGNED NOT NULL,
  bhk TINYINT UNSIGNED NOT NULL DEFAULT 0,
  baths TINYINT UNSIGNED NOT NULL DEFAULT 2,
  possession VARCHAR(60) NOT NULL DEFAULT 'Ready to Move',
  facing VARCHAR(60) NOT NULL DEFAULT 'East (Vastu Compliant)',
  rera_id VARCHAR(80) NOT NULL,
  status ENUM('Active', 'Under Offer', 'Sold') NOT NULL DEFAULT 'Active',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  image_url VARCHAR(255) NOT NULL,
  amenities_json JSON NOT NULL,
  description TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_city_intent (city, intent),
  INDEX idx_partner (partner_id),
  INDEX idx_status (status),
  CONSTRAINT fk_properties_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inquiries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id INT UNSIGNED NOT NULL,
  partner_id INT UNSIGNED NOT NULL,
  buyer_name VARCHAR(140) NOT NULL,
  buyer_contact VARCHAR(140) NOT NULL,
  visit_date DATE NOT NULL,
  visit_type VARCHAR(60) NOT NULL DEFAULT 'In-Person Site Visit',
  message TEXT NULL,
  status ENUM('New', 'Confirmed', 'Completed') NOT NULL DEFAULT 'New',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_partner_leads (partner_id, status),
  CONSTRAINT fk_inquiries_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
  CONSTRAINT fk_inquiries_partner FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
