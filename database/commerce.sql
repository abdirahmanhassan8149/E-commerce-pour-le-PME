-- =====================================================================
-- COMMERCE NOW - Base de données
-- MySQL / MariaDB - encodage utf8mb4
-- Tables principales : gestion_produit, commande, client, stock,
--                      suivi_de_vente, categorie, panier
-- Tables complémentaires : utilisateur, paiement, detail_commande, panier_detail
-- =====================================================================

CREATE DATABASE IF NOT EXISTS commerce CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE commerce;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS suivi_de_vente;
DROP TABLE IF EXISTS paiement;
DROP TABLE IF EXISTS detail_commande;
DROP TABLE IF EXISTS commande;
DROP TABLE IF EXISTS panier_detail;
DROP TABLE IF EXISTS panier;
DROP TABLE IF EXISTS stock;
DROP TABLE IF EXISTS gestion_produit;
DROP TABLE IF EXISTS client;
DROP TABLE IF EXISTS utilisateur;
DROP TABLE IF EXISTS categorie;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE utilisateur (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom VARCHAR(80) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  email VARCHAR(160) NOT NULL,
  telephone VARCHAR(30) DEFAULT NULL,
  mot_de_passe VARCHAR(255) NOT NULL,
  role ENUM('admin','client') NOT NULL DEFAULT 'client',
  statut ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_utilisateur_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorie (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  description TEXT NOT NULL,
  image VARCHAR(255) DEFAULT NULL,
  statut ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categorie_nom (nom),
  KEY idx_categorie_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gestion_produit (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  categorie_id INT UNSIGNED NOT NULL,
  nom VARCHAR(160) NOT NULL,
  slug VARCHAR(180) NOT NULL,
  description_courte VARCHAR(255) NOT NULL,
  description TEXT,
  prix DECIMAL(12,2) NOT NULL,
  prix_promo DECIMAL(12,2) DEFAULT NULL,
  image VARCHAR(255) DEFAULT NULL,
  statut ENUM('publie','brouillon') NOT NULL DEFAULT 'brouillon',
  vedette TINYINT(1) NOT NULL DEFAULT 0,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mis_a_jour DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_produit_categorie (categorie_id),
  KEY idx_produit_statut (statut),
  KEY idx_produit_vedette (vedette),
  CONSTRAINT fk_produit_categorie FOREIGN KEY (categorie_id) REFERENCES categorie (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  produit_id INT UNSIGNED NOT NULL,
  quantite INT NOT NULL DEFAULT 0,
  seuil_alerte INT NOT NULL DEFAULT 5,
  mis_a_jour DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stock_produit (produit_id),
  CONSTRAINT fk_stock_produit FOREIGN KEY (produit_id) REFERENCES gestion_produit (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE client (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  utilisateur_id INT UNSIGNED NOT NULL,
  adresse VARCHAR(255) DEFAULT NULL,
  ville VARCHAR(100) DEFAULT NULL,
  pays VARCHAR(100) NOT NULL DEFAULT 'Djibouti',
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_client_utilisateur (utilisateur_id),
  CONSTRAINT fk_client_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE panier (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id INT UNSIGNED NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mis_a_jour DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_panier_client (client_id),
  CONSTRAINT fk_panier_client FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE panier_detail (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  panier_id INT UNSIGNED NOT NULL,
  produit_id INT UNSIGNED NOT NULL,
  quantite INT NOT NULL DEFAULT 1,
  prix_unitaire DECIMAL(12,2) NOT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_panier_produit (panier_id, produit_id),
  KEY idx_panier_detail_produit (produit_id),
  CONSTRAINT fk_panier_detail_panier FOREIGN KEY (panier_id) REFERENCES panier (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_panier_detail_produit FOREIGN KEY (produit_id) REFERENCES gestion_produit (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE commande (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  numero VARCHAR(40) NOT NULL,
  client_id INT UNSIGNED NOT NULL,
  montant_total DECIMAL(12,2) NOT NULL,
  frais_livraison DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  statut ENUM('en_attente','confirmee','expediee','livree','annulee') NOT NULL DEFAULT 'en_attente',
  adresse_livraison VARCHAR(255) NOT NULL,
  ville_livraison VARCHAR(100) NOT NULL,
  telephone VARCHAR(30) NOT NULL,
  notes TEXT,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mis_a_jour DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_commande_numero (numero),
  KEY idx_commande_client (client_id),
  KEY idx_commande_statut (statut),
  KEY idx_commande_date (cree_le),
  CONSTRAINT fk_commande_client FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE detail_commande (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id INT UNSIGNED NOT NULL,
  produit_id INT UNSIGNED DEFAULT NULL,
  nom_produit VARCHAR(160) NOT NULL,
  prix_unitaire DECIMAL(12,2) NOT NULL,
  quantite INT NOT NULL DEFAULT 1,
  sous_total DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_detail_commande (commande_id),
  KEY idx_detail_produit (produit_id),
  CONSTRAINT fk_detail_commande FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_detail_produit FOREIGN KEY (produit_id) REFERENCES gestion_produit (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paiement (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id INT UNSIGNED NOT NULL,
  client_id INT UNSIGNED NOT NULL,
  montant DECIMAL(12,2) NOT NULL,
  methode ENUM('waafi','cash','di_money','mastercard','cac_pay') NOT NULL,
  statut ENUM('en_attente','verifie','echoue','rembourse') NOT NULL DEFAULT 'en_attente',
  reference VARCHAR(80) NOT NULL,
  telephone VARCHAR(30) DEFAULT NULL,
  details VARCHAR(255) DEFAULT NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verifie_le DATETIME DEFAULT NULL,
  verifie_par INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_paiement_reference (reference),
  KEY idx_paiement_commande (commande_id),
  KEY idx_paiement_client (client_id),
  KEY idx_paiement_statut (statut),
  CONSTRAINT fk_paiement_commande FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_paiement_client FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_paiement_admin FOREIGN KEY (verifie_par) REFERENCES utilisateur (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE suivi_de_vente (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  commande_id INT UNSIGNED NOT NULL,
  client_id INT UNSIGNED NOT NULL,
  montant DECIMAL(12,2) NOT NULL,
  statut ENUM('en_attente','valide','annulee') NOT NULL DEFAULT 'en_attente',
  date_vente DATE NOT NULL,
  notes TEXT,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  mis_a_jour DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suivi_commande (commande_id),
  KEY idx_suivi_client (client_id),
  KEY idx_suivi_statut (statut),
  KEY idx_suivi_date (date_vente),
  CONSTRAINT fk_suivi_commande FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_suivi_client FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Données de démonstration
-- Admin : admin@commercenow.dj / Admin@123
-- Client : client1@commercenow.dj / Client@123
-- =====================================================================

INSERT INTO utilisateur (id, nom, prenom, email, telephone, mot_de_passe, role, statut, cree_le) VALUES
(1, 'Commerce Now', 'Admin', 'admin@commercenow.dj', '77000001', '$2y$10$9w5Q5OePz0/tQDzUB46gNuDzUl7zHA4XFZXJKORVjYBDza5XdPSl.', 'admin', 'actif', '2026-01-04 09:00:00'),
(2, 'Warsama', 'Amina', 'client1@commercenow.dj', '77000007', '$2y$10$k/FBxCup7YiDSfSIXLyRgOFwshOrKaHhLR1bvXpqs2JScAPTRORRm', 'client', 'actif', '2026-02-12 10:20:00'),
(3, 'Robleh', 'Yahya', 'client2@commercenow.dj', '77000008', '$2y$10$k/FBxCup7YiDSfSIXLyRgOFwshOrKaHhLR1bvXpqs2JScAPTRORRm', 'client', 'actif', '2026-03-08 15:45:00'),
(4, 'Moussa', 'Sagal', 'client3@commercenow.dj', '77000009', '$2y$10$k/FBxCup7YiDSfSIXLyRgOFwshOrKaHhLR1bvXpqs2JScAPTRORRm', 'client', 'actif', '2026-04-21 11:10:00');

INSERT INTO client (id, utilisateur_id, adresse, ville, pays, cree_le) VALUES
(1, 2, 'Rue de Rome, Héron', 'Djibouti', 'Djibouti', '2026-02-12 10:22:00'),
(2, 3, 'Boulevard de la République', 'Djibouti', 'Djibouti', '2026-03-08 15:46:00'),
(3, 4, 'Quartier 4, Balbala', 'Djibouti', 'Djibouti', '2026-04-21 11:12:00');

INSERT INTO categorie (id, nom, slug, description, image, statut, cree_le) VALUES
(1, 'Électronique', 'electronique', 'Téléphones, audio et objets connectés.', 'assets/images/category-electronique.svg', 'actif', '2026-01-05 09:00:00'),
(2, 'Mode & Accessoires', 'mode-accessoires', 'Vêtements, chaussures et accessoires.', 'assets/images/category-mode.svg', 'actif', '2026-01-05 09:05:00'),
(3, 'Maison & Cuisine', 'maison-cuisine', 'Équipement et décoration pour la maison.', 'assets/images/category-maison.svg', 'actif', '2026-01-05 09:10:00'),
(4, 'Beauté & Soins', 'beaute-soins', 'Produits de beauté et soins du corps.', 'assets/images/category-beaute.svg', 'actif', '2026-01-05 09:15:00'),
(5, 'Sport & Loisirs', 'sport-loisirs', 'Articles pour le sport et les loisirs.', 'assets/images/category-sport.svg', 'actif', '2026-01-05 09:20:00'),
(6, 'Alimentation', 'alimentation', 'Produits alimentaires et boissons.', 'assets/images/category-alimentation.svg', 'actif', '2026-01-05 09:25:00');

INSERT INTO gestion_produit (id, categorie_id, nom, slug, description_courte, description, prix, prix_promo, image, statut, vedette, cree_le) VALUES
(1, 1, 'Smartphone Nova X', 'smartphone-nova-x', 'Smartphone 6,5 pouces avec 128 Go de stockage.', 'Smartphone performant avec écran 6,5 pouces, 128 Go de stockage et une batterie longue durée pour vous accompagner toute la journée.', 65000.00, 59900.00, 'assets/images/product-smartphone.svg', 'publie', 1, '2026-06-10 09:00:00'),
(2, 1, 'Casque Bluetooth Pulse', 'casque-bluetooth-pulse', 'Casque sans fil avec réduction de bruit.', 'Casque sans fil confortable avec réduction de bruit active et une autonomie pouvant atteindre 30 heures.', 12500.00, NULL, 'assets/images/product-headphones.svg', 'publie', 1, '2026-06-12 10:00:00'),
(3, 1, 'Montre connectée FitPro', 'montre-connectee-fitpro', 'Montre connectée avec suivi des activités.', 'Montre connectée élégante avec suivi des activités, notifications et étanchéité pour un usage quotidien.', 18500.00, NULL, 'assets/images/product-watch.svg', 'publie', 0, '2026-06-18 11:30:00'),
(4, 2, 'Sneakers Urban', 'sneakers-urban', 'Sneakers confortables pour un usage quotidien.', 'Sneakers au design moderne, légères et confortables, adaptées à toutes vos sorties quotidiennes.', 8500.00, 7490.00, 'assets/images/product-sneakers.svg', 'publie', 1, '2026-07-02 09:20:00'),
(5, 2, 'Sac à main Élégance', 'sac-a-main-elegance', 'Sac à main élégant pour toutes les occasions.', 'Sac à main au fini soigné avec compartiments pratiques, idéal pour le travail comme pour les sorties.', 9200.00, NULL, 'assets/images/product-bag.svg', 'publie', 0, '2026-07-08 14:00:00'),
(6, 3, 'Lampe LED Nordique', 'lampe-led-nordique', 'Lampe LED au design nordique.', 'Lampe LED au design épuré pour créer une ambiance chaleureuse dans votre salon ou votre bureau.', 4500.00, NULL, 'assets/images/product-lamp.svg', 'publie', 0, '2026-07-15 10:10:00'),
(7, 3, 'Blender Compact', 'blender-compact', 'Blender compact pour vos jus et smoothies.', 'Blender compact et puissant, parfait pour préparer vos jus, smoothies et sauces au quotidien.', 11500.00, NULL, 'assets/images/product-blender.svg', 'publie', 0, '2026-07-22 12:40:00'),
(8, 4, 'Crème hydratante Karité', 'creme-hydratante-karite', 'Crème enrichie au beurre de karité.', 'Crème hydratante nourrissante enrichie au beurre de karité pour une peau douce et protégée.', 2800.00, NULL, 'assets/images/product-cream.svg', 'publie', 0, '2026-08-01 09:00:00'),
(9, 4, 'Coffret soins visage', 'coffret-soins-visage', 'Coffret complet pour une routine beauté.', 'Coffret de soins visage comprenant nettoyant, sérum et crème pour une routine complète.', 6400.00, 5800.00, 'assets/images/product-skincare.svg', 'publie', 0, '2026-08-08 15:30:00'),
(10, 5, 'Ballon de football Pro', 'ballon-football-pro', 'Ballon résistant pour vos matchs.', 'Ballon de football résistant et bien équilibré, adapté aux entraînements et aux matchs.', 3900.00, NULL, 'assets/images/product-football.svg', 'publie', 0, '2026-08-15 10:00:00'),
(11, 5, 'Tapis de yoga', 'tapis-de-yoga', 'Tapis antidérapant et confortable.', 'Tapis de yoga antidérapant avec une épaisseur confortable pour vos séances de sport.', 5200.00, NULL, 'assets/images/product-yoga.svg', 'publie', 0, '2026-08-22 16:20:00'),
(12, 6, 'Café moulu premium', 'cafe-moulu-premium', 'Café moulu aux notes riches et parfumées.', 'Café moulu premium sélectionné pour ses notes riches et son arôme intense.', 1800.00, NULL, 'assets/images/product-coffee.svg', 'publie', 0, '2026-09-01 08:30:00');

INSERT INTO stock (id, produit_id, quantite, seuil_alerte, mis_a_jour) VALUES
(1, 1, 17, 5, '2026-11-13 18:10:00'),
(2, 2, 31, 8, '2026-11-10 09:00:00'),
(3, 3, 11, 5, '2026-11-13 18:10:00'),
(4, 4, 24, 5, '2026-11-13 18:10:00'),
(5, 5, 3, 5, '2026-11-04 11:30:00'),
(6, 6, 39, 10, '2026-11-13 18:10:00'),
(7, 7, 4, 5, '2026-11-12 14:20:00'),
(8, 8, 49, 10, '2026-11-10 09:00:00'),
(9, 9, 2, 5, '2026-11-01 09:00:00'),
(10, 10, 21, 8, '2026-11-10 09:00:00'),
(11, 11, 10, 5, '2026-11-13 18:10:00'),
(12, 12, 58, 15, '2026-11-12 14:20:00');

INSERT INTO panier (id, client_id, cree_le, mis_a_jour) VALUES
(1, 1, '2026-10-01 09:00:00', '2026-10-01 09:00:00'),
(2, 2, '2026-10-01 09:00:00', '2026-11-13 18:10:00'),
(3, 3, '2026-10-01 09:00:00', '2026-10-01 09:00:00');

INSERT INTO commande (id, numero, client_id, montant_total, frais_livraison, statut, adresse_livraison, ville_livraison, telephone, notes, cree_le, mis_a_jour) VALUES
(1, 'CN-20261005-A1B2C3', 1, 63700.00, 1000.00, 'livree', 'Rue de Rome, Héron', 'Djibouti', '77000007', NULL, '2026-10-05 10:15:00', '2026-10-08 16:00:00'),
(2, 'CN-20261025-D4E5F6', 2, 17400.00, 1000.00, 'livree', 'Boulevard de la République', 'Djibouti', '77000008', NULL, '2026-10-25 16:40:00', '2026-10-28 12:30:00'),
(3, 'CN-20261109-G7H8I9', 1, 24000.00, 1000.00, 'expediee', 'Rue de Rome, Héron', 'Djibouti', '77000007', 'Appeler avant la livraison.', '2026-11-09 09:05:00', '2026-11-11 10:00:00'),
(4, 'CN-20261112-J1K2L3', 3, 16100.00, 1000.00, 'confirmee', 'Quartier 4, Balbala', 'Djibouti', '77000009', NULL, '2026-11-12 14:20:00', '2026-11-12 15:00:00'),
(5, 'CN-20261113-M4N5O6', 2, 13690.00, 1000.00, 'en_attente', 'Boulevard de la République', 'Djibouti', '77000008', NULL, '2026-11-13 18:10:00', '2026-11-13 18:10:00'),
(6, 'CN-20261104-P7Q8R9', 3, 10200.00, 1000.00, 'annulee', 'Quartier 4, Balbala', 'Djibouti', '77000009', 'Annulée à la demande du client.', '2026-11-04 11:30:00', '2026-11-05 09:00:00');

INSERT INTO detail_commande (id, commande_id, produit_id, nom_produit, prix_unitaire, quantite, sous_total) VALUES
(1, 1, 1, 'Smartphone Nova X', 59900.00, 1, 59900.00),
(2, 1, 8, 'Crème hydratante Karité', 2800.00, 1, 2800.00),
(3, 2, 2, 'Casque Bluetooth Pulse', 12500.00, 1, 12500.00),
(4, 2, 10, 'Ballon de football Pro', 3900.00, 1, 3900.00),
(5, 3, 3, 'Montre connectée FitPro', 18500.00, 1, 18500.00),
(6, 3, 6, 'Lampe LED Nordique', 4500.00, 1, 4500.00),
(7, 4, 7, 'Blender Compact', 11500.00, 1, 11500.00),
(8, 4, 12, 'Café moulu premium', 1800.00, 2, 3600.00),
(9, 5, 4, 'Sneakers Urban', 7490.00, 1, 7490.00),
(10, 5, 11, 'Tapis de yoga', 5200.00, 1, 5200.00),
(11, 6, 5, 'Sac à main Élégance', 9200.00, 1, 9200.00);

INSERT INTO paiement (id, commande_id, client_id, montant, methode, statut, reference, telephone, details, cree_le, verifie_le, verifie_par) VALUES
(1, 1, 1, 63700.00, 'waafi', 'verifie', 'WAAFI-DEMO001', '77000007', NULL, '2026-10-05 10:20:00', '2026-10-05 11:00:00', 1),
(2, 2, 2, 17400.00, 'cash', 'verifie', 'CASH-DEMO002', '77000008', NULL, '2026-10-25 16:45:00', '2026-10-25 17:10:00', 1),
(3, 3, 1, 24000.00, 'mastercard', 'verifie', 'CARD-4242', NULL, 'Carte **** **** **** 4242', '2026-11-09 09:10:00', '2026-11-09 09:30:00', 1),
(4, 4, 3, 16100.00, 'di_money', 'verifie', 'DIMONEY-DEMO004', '77000009', NULL, '2026-11-12 14:25:00', '2026-11-12 15:00:00', 1),
(5, 5, 2, 13690.00, 'waafi', 'en_attente', 'WAAFI-DEMO005', '77000008', NULL, '2026-11-13 18:12:00', NULL, NULL),
(6, 6, 3, 10200.00, 'cac_pay', 'rembourse', 'CAC-7788', NULL, 'Compte CAC PAY : 7788', '2026-11-04 11:35:00', '2026-11-05 09:00:00', 1);

INSERT INTO suivi_de_vente (id, commande_id, client_id, montant, statut, date_vente, notes, cree_le, mis_a_jour) VALUES
(1, 1, 1, 63700.00, 'valide', '2026-10-05', NULL, '2026-10-05 11:00:00', '2026-10-05 11:00:00'),
(2, 2, 2, 17400.00, 'valide', '2026-10-25', NULL, '2026-10-25 17:10:00', '2026-10-25 17:10:00'),
(3, 3, 1, 24000.00, 'valide', '2026-11-09', NULL, '2026-11-09 09:30:00', '2026-11-09 09:30:00'),
(4, 4, 3, 16100.00, 'valide', '2026-11-12', NULL, '2026-11-12 15:00:00', '2026-11-12 15:00:00'),
(5, 5, 2, 13690.00, 'en_attente', '2026-11-13', NULL, '2026-11-13 18:10:00', '2026-11-13 18:10:00'),
(6, 6, 3, 10200.00, 'annulee', '2026-11-04', 'Commande annulée et paiement remboursé.', '2026-11-04 11:30:00', '2026-11-05 09:00:00');
