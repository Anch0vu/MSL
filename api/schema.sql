-- Moscow Student's League: схема БД (MySQL / MariaDB, utf8mb4).
-- Разворачивается миграцией: php api/migrate.php
-- Документ сайта хранится в таблицах d_* (spec — api/doc.php), всё остальное — сервисные таблицы API.

CREATE TABLE IF NOT EXISTS site_meta (
    id INT NOT NULL PRIMARY KEY,
    rev INT NOT NULL DEFAULT 1,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_doc (
    id INT NOT NULL PRIMARY KEY,
    rev INT NOT NULL DEFAULT 1,
    body LONGTEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_snapshots (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    rev INT NOT NULL,
    body LONGTEXT NOT NULL,
    created_at DATETIME NULL,
    KEY idx_snapshots_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Документ сайта: известные поля — колонки, неизвестные — extra (JSON).
-- Типы spec: s — строка, i — целое, b — bool, j — JSON. Колонки NULL: docObj пропускает NULL.
CREATE TABLE IF NOT EXISTS d_teams (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, name VARCHAR(191) NULL, tag VARCHAR(32) NULL, color VARCHAR(32) NULL,
    faculty VARCHAR(191) NULL, org_id VARCHAR(64) NULL, owner_id VARCHAR(64) NULL, captain_id VARCHAR(64) NULL,
    about TEXT NULL, contact VARCHAR(191) NULL, links JSON NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_players (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, nick VARCHAR(64) NULL, name VARCHAR(191) NULL, role VARCHAR(64) NULL,
    team_id VARCHAR(64) NULL, faculty VARCHAR(191) NULL, course INT NULL, country VARCHAR(64) NULL,
    about TEXT NULL, twitch VARCHAR(191) NULL, contact VARCHAR(191) NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_matches (
    pos INT NOT NULL DEFAULT 0,
    tournament_id VARCHAR(64) NULL, stage_id VARCHAR(64) NULL, `key` VARCHAR(64) NULL, `group` VARCHAR(64) NULL,
    team_a VARCHAR(64) NULL, team_b VARCHAR(64) NULL, score_a INT NULL, score_b INT NULL,
    status VARCHAR(32) NULL, date VARCHAR(64) NULL, maps JSON NULL, stream VARCHAR(255) NULL, note TEXT NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_news (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, title VARCHAR(255) NULL, date VARCHAR(64) NULL, tag VARCHAR(64) NULL,
    excerpt TEXT NULL, body LONGTEXT NULL, tournament_id VARCHAR(64) NULL, pinned TINYINT(1) NULL, cover VARCHAR(255) NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_highlights (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, title VARCHAR(255) NULL, url VARCHAR(255) NULL, date VARCHAR(64) NULL, tournament_id VARCHAR(64) NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_orgs (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, name VARCHAR(255) NULL, short VARCHAR(64) NULL, kind VARCHAR(32) NULL,
    description TEXT NULL, site VARCHAR(255) NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_tournaments (
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, name VARCHAR(255) NULL, short VARCHAR(64) NULL, status VARCHAR(32) NULL,
    start_date VARCHAR(64) NULL, end_date VARCHAR(64) NULL, prize VARCHAR(191) NULL, format VARCHAR(64) NULL,
    max_teams INT NULL, description TEXT NULL, rules LONGTEXT NULL,
    extra JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_tournament_teams (
    tournament_id VARCHAR(64) NOT NULL,
    pos INT NOT NULL DEFAULT 0,
    team_id VARCHAR(64) NOT NULL,
    PRIMARY KEY (tournament_id, pos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_stages (
    tournament_id VARCHAR(64) NOT NULL,
    pos INT NOT NULL DEFAULT 0,
    id VARCHAR(64) NULL, type VARCHAR(32) NULL, name VARCHAR(191) NULL, bo INT NULL, advance INT NULL,
    size INT NULL, final_bo INT NULL, third_place TINYINT(1) NULL, groups JSON NULL, seeds JSON NULL,
    extra JSON NULL,
    PRIMARY KEY (tournament_id, pos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_settings (
    k VARCHAR(191) NOT NULL PRIMARY KEY,
    v LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS d_meta (
    k VARCHAR(191) NOT NULL PRIMARY KEY,
    v LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    login VARCHAR(32) NOT NULL,
    pass_hash VARCHAR(255) NOT NULL DEFAULT '',
    name VARCHAR(191) NOT NULL DEFAULT '',
    nick VARCHAR(64) NULL DEFAULT NULL,
    role VARCHAR(32) NOT NULL DEFAULT '',
    org_id VARCHAR(64) NOT NULL DEFAULT '',
    contact VARCHAR(191) NOT NULL DEFAULT '',
    twitch VARCHAR(191) NOT NULL DEFAULT '',
    bio TEXT NULL,
    position VARCHAR(64) NULL DEFAULT NULL,
    mmr INT NULL DEFAULT NULL,
    discord VARCHAR(64) NOT NULL DEFAULT '',
    show_contact TINYINT(1) NOT NULL DEFAULT 0,
    persona JSON NULL,
    games JSON NULL,
    links JSON NULL,
    accent VARCHAR(32) NOT NULL DEFAULT '',
    banner VARCHAR(255) NOT NULL DEFAULT '',
    tagline VARCHAR(255) NOT NULL DEFAULT '',
    lft TINYINT(1) NOT NULL DEFAULT 0,
    lft_note VARCHAR(200) NOT NULL DEFAULT '',
    steam_id BIGINT UNSIGNED NULL DEFAULT NULL,
    steam_verified TINYINT(1) NOT NULL DEFAULT 0,
    rank_tier INT NULL DEFAULT NULL,
    leaderboard_rank INT NULL DEFAULT NULL,
    dota_mmr INT NULL DEFAULT NULL,
    dota_name VARCHAR(64) NOT NULL DEFAULT '',
    dota_at DATETIME NULL DEFAULT NULL,
    cs_premier INT NULL DEFAULT NULL,
    faceit_level INT NULL DEFAULT NULL,
    faceit_elo INT NULL DEFAULT NULL,
    dl_badge VARCHAR(64) NULL DEFAULT NULL,
    tg_chat BIGINT NULL DEFAULT NULL,
    banned TINYINT(1) NOT NULL DEFAULT 0,
    avatar MEDIUMBLOB NULL,
    avatar_mime VARCHAR(64) NOT NULL DEFAULT '',
    avatar_v INT NOT NULL DEFAULT 0,
    message TEXT NULL,
    created_at DATETIME NULL,
    UNIQUE KEY idx_users_login (login),
    KEY idx_users_steam (steam_id),
    KEY idx_users_org (org_id),
    KEY idx_users_tg (tg_chat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS applications (
    id VARCHAR(64) NOT NULL PRIMARY KEY,
    kind VARCHAR(16) NOT NULL DEFAULT 'team',
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    tournament_id VARCHAR(64) NOT NULL DEFAULT '',
    user_id VARCHAR(32) NOT NULL DEFAULT '',
    org_id VARCHAR(64) NOT NULL DEFAULT '',
    faculty VARCHAR(80) NOT NULL DEFAULT '',
    contact VARCHAR(120) NOT NULL DEFAULT '',
    comment VARCHAR(500) NOT NULL DEFAULT '',
    team_name VARCHAR(120) NULL DEFAULT NULL,
    team_tag VARCHAR(24) NULL DEFAULT NULL,
    captain VARCHAR(32) NULL DEFAULT NULL,
    players JSON NULL,
    nick VARCHAR(32) NULL DEFAULT NULL,
    role VARCHAR(32) NULL DEFAULT NULL,
    twitch VARCHAR(40) NULL DEFAULT NULL,
    course INT NULL DEFAULT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NULL,
    decided_at DATETIME NULL,
    KEY idx_apps_status (status, created_at),
    KEY idx_apps_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kv (
    k VARCHAR(191) NOT NULL PRIMARY KEY,
    v LONGTEXT NOT NULL,
    exp INT NOT NULL DEFAULT 0,
    KEY idx_kv_exp (exp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    bucket VARCHAR(64) NOT NULL,
    ip_hash VARCHAR(64) NOT NULL,
    ts INT NOT NULL,
    KEY idx_rl (bucket, ip_hash, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
    id VARCHAR(64) NOT NULL PRIMARY KEY,
    user_id VARCHAR(32) NULL DEFAULT NULL,
    name VARCHAR(191) NOT NULL DEFAULT '',
    contact VARCHAR(191) NOT NULL DEFAULT '',
    text TEXT NOT NULL,
    answer TEXT NULL,
    published TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NULL,
    answered_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS team_media (
    team_id VARCHAR(64) NOT NULL,
    kind VARCHAR(32) NOT NULL,
    mime VARCHAR(64) NOT NULL DEFAULT '',
    data MEDIUMBLOB NULL,
    v INT NOT NULL DEFAULT 0,
    PRIMARY KEY (team_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- OBS source credentials: хранится только SHA-256 дайджест токена.
CREATE TABLE IF NOT EXISTS obs_scene_keys (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner_id VARCHAR(32) NULL DEFAULT NULL,
    label VARCHAR(191) NOT NULL DEFAULT '',
    token_hash CHAR(64) NOT NULL,
    created_at DATETIME NULL,
    expires_at DATETIME NULL,
    revoked_at DATETIME NULL DEFAULT NULL,
    last_used_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY idx_obs_token (token_hash),
    KEY idx_obs_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bot API: токены ботов. Хранится только SHA-256 дайджест, plaintext — один раз при выдаче.
CREATE TABLE IF NOT EXISTS bot_tokens (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    label VARCHAR(120) NOT NULL DEFAULT '',
    kind VARCHAR(16) NOT NULL DEFAULT 'generic',
    token_hash CHAR(64) NOT NULL,
    scopes VARCHAR(191) NOT NULL DEFAULT 'read',
    owner_id VARCHAR(32) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    expires_at DATETIME NULL DEFAULT NULL,
    revoked_at DATETIME NULL DEFAULT NULL,
    last_used_at DATETIME NULL DEFAULT NULL,
    UNIQUE KEY idx_bot_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bot API: внешние личности (telegram/discord/…), привязанные к игроку лиги.
CREATE TABLE IF NOT EXISTS bot_links (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    provider VARCHAR(16) NOT NULL,
    external_id VARCHAR(64) NOT NULL,
    user_id VARCHAR(32) NOT NULL,
    username VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY idx_bot_ext (provider, external_id),
    UNIQUE KEY idx_bot_user (provider, user_id),
    KEY idx_bot_links_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
