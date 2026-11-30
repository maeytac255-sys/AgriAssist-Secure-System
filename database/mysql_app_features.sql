USE it107_secure_system;

CREATE TABLE IF NOT EXISTS pest_information (
    pest_slug VARCHAR(80) NOT NULL PRIMARY KEY,
    scientific_name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'Insects',
    description TEXT NOT NULL,
    symptoms TEXT NOT NULL,
    damage TEXT NOT NULL,
    management TEXT NOT NULL,
    CONSTRAINT fk_pest_information_catalog
        FOREIGN KEY (pest_slug) REFERENCES pests(slug) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO pest_information
    (pest_slug, scientific_name, category, description, symptoms, damage, management)
VALUES
    ('brown-planthopper', 'Nilaparvata lugens', 'Planthoppers',
     'A sap-sucking rice pest that can occur in rice fields and may cause hopperburn when populations become high.',
     'Yellowing, wilting, weak plants and hopperburn.',
     'Heavy infestations can reduce plant vigor and yield.',
     'Scout regularly, avoid excessive nitrogen, conserve natural enemies, and follow locally recommended integrated pest management practices.'),
    ('green-leafhopper', 'Nephotettix spp.', 'Planthoppers',
     'A green sap-sucking hopper commonly associated with rice plants.',
     'Yellowing or reduced plant vigor and visible hopper presence.',
     'Feeding can weaken plants and some species can contribute to disease transmission.',
     'Monitor fields, conserve natural enemies, manage weeds and apply recommended controls only when justified.'),
    ('leaf-folder', 'Cnaphalocrocis spp.', 'Leaf feeders',
     'A caterpillar that folds or rolls rice leaves and feeds within the folded leaf.',
     'Folded leaves, scraped leaf tissue and reduced green leaf area.',
     'Reduced photosynthetic area can weaken plants when damage is severe.',
     'Scout regularly, conserve beneficial insects and use integrated management based on field conditions.'),
    ('rice-bug', 'Leptocorisa spp.', 'Grain pests',
     'A rice pest that can feed on developing grains.',
     'Visible bugs around panicles and grain discoloration or damage.',
     'Feeding can reduce grain quality and may contribute to unfilled or damaged grains.',
     'Monitor during reproductive stages and use integrated pest management practices recommended for the locality.'),
    ('stem-borer', 'Scirpophaga spp. / Chilo spp.', 'Stem borers',
     'A larval pest group that tunnels into rice stems.',
     'Deadhearts during vegetative growth and whiteheads during reproductive growth.',
     'Damaged stems can reduce productive tillers and filled grains.',
     'Use field scouting, resistant varieties where available, sanitation and integrated pest management.'),
    ('whorl-maggot', 'Hydrellia spp.', 'Leaf feeders',
     'A small fly pest whose larvae can damage young rice leaves in the whorl.',
     'Whitish or damaged young leaves and injury in the whorl.',
     'Severe injury can reduce leaf development and plant vigor.',
     'Monitor young rice, maintain appropriate crop management and follow locally recommended controls.')
ON DUPLICATE KEY UPDATE
    scientific_name = VALUES(scientific_name),
    category = VALUES(category),
    description = VALUES(description),
    symptoms = VALUES(symptoms),
    damage = VALUES(damage),
    management = VALUES(management);

CREATE TABLE IF NOT EXISTS identifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    pest_slug VARCHAR(80) NULL,
    image_filename VARCHAR(255) NOT NULL,
    predicted_label VARCHAR(120) NOT NULL,
    confidence DECIMAL(5,2) NOT NULL DEFAULT 0,
    detection_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    model_name VARCHAR(120) NOT NULL DEFAULT 'YOLOv8 CNN',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_identifications_user_created (user_id, created_at),
    KEY idx_identifications_pest (pest_slug),
    CONSTRAINT fk_identifications_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_identifications_pest
        FOREIGN KEY (pest_slug) REFERENCES pests(slug) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS community_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    content TEXT NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'Experiences',
    image_path VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_community_created (created_at),
    KEY idx_community_user_created (user_id, created_at),
    CONSTRAINT fk_community_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    content TEXT NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'Pest Control',
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tips_title (title),
    KEY idx_tips_published_created (is_published, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    content TEXT NOT NULL,
    severity ENUM('INFO','IMPORTANT','HIGH') NOT NULL DEFAULT 'INFO',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_alerts_title (title),
    KEY idx_alerts_active_created (is_active, created_at)
) ENGINE=InnoDB;

INSERT INTO tips (title, content, category, is_published)
VALUES
    ('Scout Rice Fields Regularly',
     'Inspect rice plants regularly for hopper presence, folded leaves, deadhearts, whiteheads, grain damage and unusual leaf injury.',
     'Pest Control', 1),
    ('Use Integrated Pest Management',
     'Combine monitoring, cultural practices, resistant varieties where available, biological control and properly timed interventions.',
     'Pest Control', 1),
    ('Avoid Excessive Nitrogen',
     'Follow locally recommended fertilizer rates because excessive nitrogen can produce lush growth that may favor some insect pests.',
     'Fertilizer', 1),
    ('Record Pest Observations',
     'Record the date, field location, pest observed and action taken to support future farm decisions.',
     'Farm Records', 1)
ON DUPLICATE KEY UPDATE
    content = VALUES(content),
    category = VALUES(category),
    is_published = VALUES(is_published);

INSERT INTO alerts (title, content, severity, is_active)
VALUES
    ('Rice Pest Monitoring Reminder',
     'Inspect rice fields regularly and document unusual pest presence or damage.',
     'INFO', 1),
    ('AgriAssist Decision-Support Notice',
     'Identification results are preliminary decision support. Confirm uncertain cases with a qualified agricultural technician or appropriate agricultural authority.',
     'IMPORTANT', 1)
ON DUPLICATE KEY UPDATE
    content = VALUES(content),
    severity = VALUES(severity),
    is_active = VALUES(is_active);
