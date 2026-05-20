-- ============================================================
--  EventHub Pro — Schéma Base de Données
--  MySQL / MariaDB
-- ============================================================

CREATE DATABASE IF NOT EXISTS eventhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eventhub;

-- ── Utilisateurs (organisateurs) ────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120)  NOT NULL,
    email      VARCHAR(180)  NOT NULL UNIQUE,
    password   VARCHAR(255)  NOT NULL,   -- bcrypt hash
    role       ENUM('admin','organizer') DEFAULT 'organizer',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Événements ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS events (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200)  NOT NULL,
    description TEXT,
    date        DATETIME      NOT NULL,
    location    VARCHAR(200)  NOT NULL,
    capacity    INT           NOT NULL CHECK (capacity > 0),
    category    ENUM('tech','design','business','science') NOT NULL,
    color       VARCHAR(10)   DEFAULT '#2563eb',
    org_email   VARCHAR(180)  NOT NULL,
    created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Inscriptions ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS registrations (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    event_id   INT           NOT NULL,
    name       VARCHAR(120)  NOT NULL,
    email      VARCHAR(180)  NOT NULL,
    ticket_ref VARCHAR(32)   NOT NULL UNIQUE,  -- référence unique ticket PDF
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE KEY unique_event_email (event_id, email)          -- pas de doublon
) ENGINE=InnoDB;

-- ── Vue : inscriptions par événement ────────────────────────
CREATE OR REPLACE VIEW event_stats AS
    SELECT
        e.id,
        e.title,
        e.category,
        e.date,
        e.location,
        e.capacity,
        e.color,
        e.org_email,
        e.description,
        COUNT(r.id) AS registered
    FROM events e
    LEFT JOIN registrations r ON r.event_id = e.id
    GROUP BY e.id;

-- ── Données de démo ─────────────────────────────────────────
-- ⚠️  REMPLIR : adaptez dates/capacités selon votre contexte
INSERT INTO users (name, email, password, role) VALUES
('Admin ENSA', 'admin@ensa.ma', '$2y$12$PLACEHOLDER_HASH', 'admin');
-- Générer le vrai hash avec : php -r "echo password_hash('votre_mdp', PASSWORD_BCRYPT);"

INSERT INTO events (title, description, date, location, capacity, category, color, org_email) VALUES
('DevFest Marrakech 2025',
 'La grande conférence tech de Marrakech. Talks, ateliers et networking.',
 '2025-09-20 09:00:00', 'ENSA Marrakech', 200, 'tech', '#2563eb', 'admin@ensa.ma'),
('UX Design Workshop',
 'Atelier intensif UX : prototypage, tests utilisateurs, Figma avancé.',
 '2025-07-28 14:00:00', 'École Nationale des Arts, Marrakech', 30, 'design', '#7c3aed', 'admin@ensa.ma'),
('Hackathon FinTech Maroc',
 '48h pour construire une solution fintech innovante. Prix : 50 000 MAD.',
 '2025-08-15 08:00:00', 'CBI Marrakech', 80, 'tech', '#0d9488', 'admin@ensa.ma'),
('Conférence IA & Médecine',
 'Comment l\'IA transforme le diagnostic médical au Maroc.',
 '2025-10-10 10:00:00', 'Hôpital Ibn Tofail, Marrakech', 120, 'science', '#dc2626', 'admin@ensa.ma'),
('Startup Weekend Marrakech',
 '54h pour lancer votre startup. Mentors, jury, pitchs et réseautage.',
 '2025-08-30 18:00:00', 'Université Cadi Ayyad', 60, 'business', '#ea580c', 'admin@ensa.ma'),
('PHP & MVC Day',
 'Journée PHP 8.x, MVC natif, bonnes pratiques et sécurité.',
 '2025-11-08 09:30:00', 'ENSA Marrakech — Amphi A', 5, 'tech', '#0f1f3d', 'admin@ensa.ma');

-- ── Colonne anti-doublon alerte 80% (ajoutée pour la logique MVC) ──
ALTER TABLE events ADD COLUMN IF NOT EXISTS alert_sent TINYINT(1) DEFAULT 0;

-- ── Index optimisé pour recherche par date et catégorie (Partie 1.1) ──
CREATE INDEX IF NOT EXISTS idx_events_date_cat ON events (date, category);
