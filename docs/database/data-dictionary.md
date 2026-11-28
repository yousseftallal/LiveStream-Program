# MySQL data dictionary

Generated from [`database/schema/mysql.sql`](../../database/schema/mysql.sql). Column names, types, nullability, defaults, foreign keys, unique constraints, checks and indexes in that DDL are canonical. Rebuild this file with `python database/scripts/generate_schema_docs.py`.

**Table count:** 96
**Foreign key count:** 168

## `users`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `username` | `VARCHAR(32) NOT NULL` |
| `email` | `VARCHAR(254) NULL` |
| `phone_e164` | `VARCHAR(20) NULL` |
| `password_hash` | `VARCHAR(255) NOT NULL` |
| `account_status` | `VARCHAR(24) NOT NULL DEFAULT 'active'` |
| `email_verified_at` | `TIMESTAMP(6) NULL` |
| `phone_verified_at` | `TIMESTAMP(6) NULL` |
| `last_active_at` | `TIMESTAMP(6) NULL` |
| `registered_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_users_username (username)`
- `UNIQUE KEY uq_users_email (email)`
- `UNIQUE KEY uq_users_phone (phone_e164)`
- `KEY ix_users_status_registered (account_status, registered_at)`
- `KEY ix_users_last_active (last_active_at)`
- `CONSTRAINT ck_users_status CHECK (account_status IN ('active','pending','suspended','banned','deactivated'))`

## `user_profiles`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `display_name` | `VARCHAR(80) NOT NULL` |
| `bio` | `VARCHAR(500) NULL` |
| `avatar_url` | `VARCHAR(2048) NULL` |
| `cover_url` | `VARCHAR(2048) NULL` |
| `gender` | `VARCHAR(24) NULL` |
| `birth_date` | `DATE NULL` |
| `country_code` | `CHAR(2) NULL` |
| `region` | `VARCHAR(100) NULL` |
| `city` | `VARCHAR(100) NULL` |
| `profile_visibility` | `VARCHAR(16) NOT NULL DEFAULT 'public'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id)`
- `KEY ix_profiles_country_region (country_code, region)`
- `CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_profiles_visibility CHECK (profile_visibility IN ('public','followers','private'))`

## `user_settings`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `language_code` | `VARCHAR(12) NOT NULL DEFAULT 'en'` |
| `timezone` | `VARCHAR(64) NOT NULL DEFAULT 'UTC'` |
| `privacy_settings` | `JSON NOT NULL` |
| `notification_settings` | `JSON NOT NULL` |
| `playback_settings` | `JSON NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id)`
- `CONSTRAINT fk_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `user_devices`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `device_uuid` | `CHAR(36) NOT NULL` |
| `platform` | `VARCHAR(16) NOT NULL` |
| `app_version` | `VARCHAR(32) NULL` |
| `push_token_encrypted` | `TEXT NULL` |
| `push_token_hash` | `BINARY(32) NULL` |
| `last_seen_at` | `TIMESTAMP(6) NULL` |
| `revoked_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_devices_uuid (user_id, device_uuid)`
- `UNIQUE KEY uq_user_devices_id_user (id, user_id)`
- `UNIQUE KEY uq_user_devices_push_hash (push_token_hash)`
- `KEY ix_user_devices_user_active (user_id, revoked_at, last_seen_at)`
- `CONSTRAINT fk_devices_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_devices_platform CHECK (platform IN ('ios','android','web','other'))`

## `user_sessions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `device_id` | `BIGINT UNSIGNED NULL` |
| `token_hash` | `BINARY(32) NOT NULL` |
| `ip_address` | `VARBINARY(16) NULL` |
| `user_agent` | `VARCHAR(512) NULL` |
| `expires_at` | `TIMESTAMP(6) NOT NULL` |
| `revoked_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_sessions_token (token_hash)`
- `KEY ix_user_sessions_user_expiry (user_id, expires_at)`
- `CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_sessions_device_owner FOREIGN KEY (device_id, user_id) REFERENCES user_devices(id, user_id) ON DELETE CASCADE`

## `user_social_accounts`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `provider` | `VARCHAR(32) NOT NULL` |
| `provider_user_id` | `VARCHAR(191) NOT NULL` |
| `provider_email` | `VARCHAR(254) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_social_provider_identity (provider, provider_user_id)`
- `UNIQUE KEY uq_user_social_provider (user_id, provider)`
- `CONSTRAINT fk_social_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `verification_codes`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NULL` |
| `destination` | `VARCHAR(254) NOT NULL` |
| `channel` | `VARCHAR(16) NOT NULL` |
| `purpose` | `VARCHAR(32) NOT NULL` |
| `code_hash` | `BINARY(32) NOT NULL` |
| `attempts` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` |
| `expires_at` | `TIMESTAMP(6) NOT NULL` |
| `consumed_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_verification_destination (destination, purpose, expires_at)`
- `KEY ix_verification_user (user_id, created_at)`
- `CONSTRAINT fk_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_verification_channel CHECK (channel IN ('email','sms','voice'))`

## `user_roles`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(64) NOT NULL` |
| `slug` | `VARCHAR(64) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `is_system` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_roles_slug (slug)`

## `user_role_assignments`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_role_id` | `BIGINT UNSIGNED NOT NULL` |
| `assigned_by` | `BIGINT UNSIGNED NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'active'` |
| `assigned_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `expires_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_role_assignment (user_id, user_role_id)`
- `KEY ix_user_role_assignments_role (user_role_id, status, user_id)`
- `CONSTRAINT fk_user_role_assignments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_user_role_assignments_role FOREIGN KEY (user_role_id) REFERENCES user_roles(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_user_role_assignments_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_user_role_assignments_status CHECK (status IN ('active','revoked','expired'))`

## `admin_users`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(120) NOT NULL` |
| `email` | `VARCHAR(254) NOT NULL` |
| `password_hash` | `VARCHAR(255) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'active'` |
| `mfa_secret_encrypted` | `VARBINARY(512) NULL` |
| `last_login_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_admin_users_email (email)`
- `CONSTRAINT ck_admin_users_status CHECK (status IN ('active','disabled','locked'))`

## `admin_roles`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(64) NOT NULL` |
| `slug` | `VARCHAR(64) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `is_system` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_admin_roles_slug (slug)`

## `admin_permissions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(100) NOT NULL` |
| `slug` | `VARCHAR(120) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_admin_permissions_slug (slug)`

## `admin_user_roles`

### Columns

| Column | Definition |
|---|---|
| `admin_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `admin_role_id` | `BIGINT UNSIGNED NOT NULL` |
| `assigned_by` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (admin_user_id, admin_role_id)`
- `CONSTRAINT fk_admin_user_roles_admin FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_admin_user_roles_role FOREIGN KEY (admin_role_id) REFERENCES admin_roles(id) ON DELETE CASCADE`
- `CONSTRAINT fk_admin_user_roles_assigner FOREIGN KEY (assigned_by) REFERENCES admin_users(id) ON DELETE SET NULL`

## `admin_role_permissions`

### Columns

| Column | Definition |
|---|---|
| `admin_role_id` | `BIGINT UNSIGNED NOT NULL` |
| `admin_permission_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (admin_role_id, admin_permission_id)`
- `CONSTRAINT fk_role_permissions_role FOREIGN KEY (admin_role_id) REFERENCES admin_roles(id) ON DELETE CASCADE`
- `CONSTRAINT fk_role_permissions_permission FOREIGN KEY (admin_permission_id) REFERENCES admin_permissions(id) ON DELETE CASCADE`

## `user_followers`

### Columns

| Column | Definition |
|---|---|
| `follower_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `followed_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (follower_user_id, followed_user_id)`
- `KEY ix_followers_reverse (followed_user_id, follower_user_id)`
- `CONSTRAINT fk_followers_follower FOREIGN KEY (follower_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_followers_followed FOREIGN KEY (followed_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_followers_not_self CHECK (follower_user_id <> followed_user_id)`

## `user_friends`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_low_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_high_id` | `BIGINT UNSIGNED NOT NULL` |
| `requested_by` | `BIGINT UNSIGNED NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `requested_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `responded_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_friends_pair (user_low_id, user_high_id)`
- `KEY ix_friends_user_status_low (user_low_id, status)`
- `KEY ix_friends_user_status_high (user_high_id, status)`
- `CONSTRAINT fk_friends_low FOREIGN KEY (user_low_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_friends_high FOREIGN KEY (user_high_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_friends_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_friends_order CHECK (user_low_id < user_high_id)`
- `CONSTRAINT ck_friends_status CHECK (status IN ('pending','accepted','declined','cancelled'))`

## `user_relationships`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `source_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `target_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `relationship_type` | `VARCHAR(24) NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `expires_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_relationship (source_user_id, target_user_id, relationship_type)`
- `KEY ix_user_relationship_target (target_user_id, relationship_type)`
- `CONSTRAINT fk_relationship_source FOREIGN KEY (source_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_relationship_target FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_relationship_not_self CHECK (source_user_id <> target_user_id)`

## `user_visitors`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `visited_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `visitor_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `first_visited_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `last_visited_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `visit_count` | `INT UNSIGNED NOT NULL DEFAULT 1` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_visitors_pair (visited_user_id, visitor_user_id)`
- `KEY ix_user_visitors_recent (visited_user_id, last_visited_at)`
- `CONSTRAINT fk_visitors_visited FOREIGN KEY (visited_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_visitors_visitor FOREIGN KEY (visitor_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_visitors_not_self CHECK (visited_user_id <> visitor_user_id)`

## `user_blocks`

### Columns

| Column | Definition |
|---|---|
| `blocker_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `blocked_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `reason` | `VARCHAR(255) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (blocker_user_id, blocked_user_id)`
- `KEY ix_user_blocks_blocked (blocked_user_id, blocker_user_id)`
- `CONSTRAINT fk_blocks_blocker FOREIGN KEY (blocker_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_blocks_blocked FOREIGN KEY (blocked_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_blocks_not_self CHECK (blocker_user_id <> blocked_user_id)`

## `social_posts`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `content_text` | `TEXT NULL` |
| `content_format` | `VARCHAR(16) NOT NULL DEFAULT 'post'` |
| `visibility` | `VARCHAR(16) NOT NULL DEFAULT 'public'` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'published'` |
| `location_name` | `VARCHAR(160) NULL` |
| `published_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_posts_feed (status, visibility, published_at, id)`
- `KEY ix_posts_user (user_id, status, published_at)`
- `CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_posts_format CHECK (content_format IN ('post','short_video'))`
- `CONSTRAINT ck_posts_visibility CHECK (visibility IN ('public','followers','private'))`
- `CONSTRAINT ck_posts_status CHECK (status IN ('draft','published','hidden','removed'))`

## `post_media`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `post_id` | `BIGINT UNSIGNED NOT NULL` |
| `media_type` | `VARCHAR(16) NOT NULL` |
| `storage_key` | `VARCHAR(1024) NOT NULL` |
| `thumbnail_key` | `VARCHAR(1024) NULL` |
| `mime_type` | `VARCHAR(128) NOT NULL` |
| `byte_size` | `BIGINT UNSIGNED NOT NULL` |
| `duration_ms` | `INT UNSIGNED NULL` |
| `width_px` | `SMALLINT UNSIGNED NULL` |
| `height_px` | `SMALLINT UNSIGNED NULL` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_post_media_order (post_id, sort_order)`
- `CONSTRAINT fk_post_media_post FOREIGN KEY (post_id) REFERENCES social_posts(id) ON DELETE CASCADE`
- `CONSTRAINT ck_post_media_type CHECK (media_type IN ('image','video'))`

## `user_likes`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `target_type` | `VARCHAR(24) NOT NULL` |
| `target_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_like_target (user_id, target_type, target_id)`
- `KEY ix_user_likes_target (target_type, target_id, created_at)`
- `CONSTRAINT fk_user_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT ck_user_likes_type CHECK (target_type IN ('user_profile','social_post'))`

## `user_comments`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `profile_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `author_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `body` | `VARCHAR(2000) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'visible'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_user_comments_profile (profile_user_id, status, created_at)`
- `CONSTRAINT fk_user_comments_profile FOREIGN KEY (profile_user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_user_comments_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE RESTRICT`

## `post_likes`

### Columns

| Column | Definition |
|---|---|
| `post_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (post_id, user_id)`
- `KEY ix_post_likes_user (user_id, created_at)`
- `CONSTRAINT fk_post_likes_post FOREIGN KEY (post_id) REFERENCES social_posts(id) ON DELETE CASCADE`
- `CONSTRAINT fk_post_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `post_comments`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `post_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `parent_comment_id` | `BIGINT UNSIGNED NULL` |
| `body` | `VARCHAR(2000) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'visible'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_post_comments_post (post_id, status, created_at)`
- `KEY ix_post_comments_parent (parent_comment_id)`
- `CONSTRAINT fk_post_comments_post FOREIGN KEY (post_id) REFERENCES social_posts(id) ON DELETE CASCADE`
- `CONSTRAINT fk_post_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_post_comments_parent FOREIGN KEY (parent_comment_id) REFERENCES post_comments(id) ON DELETE SET NULL`

## `post_shares`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `post_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `share_target` | `VARCHAR(16) NOT NULL DEFAULT 'internal'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_post_shares_post (post_id, created_at)`
- `KEY ix_post_shares_user (user_id, created_at)`
- `CONSTRAINT fk_post_shares_post FOREIGN KEY (post_id) REFERENCES social_posts(id) ON DELETE CASCADE`
- `CONSTRAINT fk_post_shares_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `user_reports`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `reporter_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `reported_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `context_type` | `VARCHAR(24) NULL` |
| `context_id` | `BIGINT UNSIGNED NULL` |
| `reason_code` | `VARCHAR(48) NOT NULL` |
| `details` | `VARCHAR(2000) NULL` |
| `status` | `VARCHAR(20) NOT NULL DEFAULT 'open'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_user_reports_queue (status, created_at)`
- `KEY ix_user_reports_target (reported_user_id, created_at)`
- `CONSTRAINT fk_user_reports_reporter FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_user_reports_target FOREIGN KEY (reported_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_user_reports_not_self CHECK (reporter_user_id <> reported_user_id)`

## `live_room_categories`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(80) NOT NULL` |
| `slug` | `VARCHAR(80) NOT NULL` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_live_categories_slug (slug)`
- `KEY ix_live_categories_active (is_active, sort_order)`

## `live_rooms`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `host_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `category_id` | `BIGINT UNSIGNED NULL` |
| `title` | `VARCHAR(120) NOT NULL` |
| `cover_url` | `VARCHAR(2048) NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'scheduled'` |
| `provider` | `VARCHAR(16) NOT NULL` |
| `provider_channel_id` | `VARCHAR(191) NOT NULL` |
| `provider_metadata` | `JSON NULL` |
| `visibility` | `VARCHAR(16) NOT NULL DEFAULT 'public'` |
| `started_at` | `TIMESTAMP(6) NULL` |
| `ended_at` | `TIMESTAMP(6) NULL` |
| `peak_viewer_count` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `current_viewer_count` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_live_provider_channel (provider, provider_channel_id)`
- `KEY ix_live_rooms_discovery (status, visibility, category_id, started_at)`
- `KEY ix_live_rooms_host (host_user_id, status, started_at)`
- `CONSTRAINT fk_live_rooms_host FOREIGN KEY (host_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_live_rooms_category FOREIGN KEY (category_id) REFERENCES live_room_categories(id) ON DELETE SET NULL`
- `CONSTRAINT ck_live_room_status CHECK (status IN ('scheduled','live','ended','cancelled','suspended'))`
- `CONSTRAINT ck_live_room_provider CHECK (provider IN ('agora','livekit'))`
- `CONSTRAINT ck_live_room_visibility CHECK (visibility IN ('public','followers','private'))`

## `live_room_hosts`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `host_role` | `VARCHAR(16) NOT NULL DEFAULT 'cohost'` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `left_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id, user_id)`
- `KEY ix_live_room_hosts_user (user_id, joined_at)`
- `CONSTRAINT fk_live_room_hosts_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_room_hosts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_live_room_host_role CHECK (host_role IN ('owner','cohost'))`

## `live_room_participants`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `role` | `VARCHAR(16) NOT NULL` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `left_at` | `TIMESTAMP(6) NULL` |
| `metadata` | `JSON NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_live_participants_room_active (room_id, left_at, joined_at)`
- `KEY ix_live_participants_user (user_id, joined_at)`
- `CONSTRAINT fk_live_participants_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_participants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_live_participants_role CHECK (role IN ('host','speaker','guest'))`

## `live_room_viewers`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NULL` |
| `session_uuid` | `CHAR(36) NOT NULL` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `left_at` | `TIMESTAMP(6) NULL` |
| `watch_seconds` | `INT UNSIGNED NULL` |
| `country_code` | `CHAR(2) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_live_viewer_session (session_uuid)`
- `KEY ix_live_viewers_room_time (room_id, joined_at, id)`
- `KEY ix_live_viewers_user_time (user_id, joined_at)`
- `CONSTRAINT fk_live_viewers_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_viewers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL`

## `live_room_messages`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `sender_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `client_message_id` | `CHAR(36) NULL` |
| `message_type` | `VARCHAR(16) NOT NULL DEFAULT 'text'` |
| `body` | `VARCHAR(2000) NOT NULL` |
| `metadata` | `JSON NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_live_message_client (room_id, sender_user_id, client_message_id)`
- `KEY ix_live_messages_room_page (room_id, id)`
- `KEY ix_live_messages_sender (sender_user_id, created_at)`
- `CONSTRAINT fk_live_messages_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_live_message_type CHECK (message_type IN ('text','system','gift','notice'))`

## `live_room_events`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `actor_user_id` | `BIGINT UNSIGNED NULL` |
| `event_type` | `VARCHAR(40) NOT NULL` |
| `payload` | `JSON NOT NULL` |
| `occurred_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_live_events_room_time (room_id, occurred_at, id)`
- `CONSTRAINT fk_live_events_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL`

## `live_room_settings`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `chat_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `comments_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `gifts_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `followers_only_chat` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `allow_guest_speakers` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `settings` | `JSON NOT NULL` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id)`
- `CONSTRAINT fk_live_settings_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`

## `live_room_moderators`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `appointed_by` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id, user_id)`
- `CONSTRAINT fk_live_moderators_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_moderators_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_moderators_by FOREIGN KEY (appointed_by) REFERENCES users(id) ON DELETE RESTRICT`

## `live_room_bans`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `banned_by` | `BIGINT UNSIGNED NOT NULL` |
| `reason` | `VARCHAR(255) NULL` |
| `expires_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id, user_id)`
- `KEY ix_live_bans_user (user_id, expires_at)`
- `CONSTRAINT fk_live_bans_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_bans_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_live_bans_by FOREIGN KEY (banned_by) REFERENCES users(id) ON DELETE RESTRICT`

## `live_room_statistics`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `bucket_start` | `TIMESTAMP(6) NOT NULL` |
| `viewer_count` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `unique_viewers` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `messages_count` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `gifts_coin_value` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `watch_seconds` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_live_stats_bucket (room_id, bucket_start)`
- `KEY ix_live_stats_time (bucket_start)`
- `CONSTRAINT fk_live_stats_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE CASCADE`

## `wallets`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NULL` |
| `account_code` | `VARCHAR(64) NULL` |
| `wallet_type` | `VARCHAR(24) NOT NULL` |
| `unit_code` | `VARCHAR(12) NOT NULL DEFAULT 'COIN'` |
| `available_balance` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `held_balance` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `version` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'active'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_wallet_user_kind_unit (user_id, wallet_type, unit_code)`
- `UNIQUE KEY uq_wallet_account_code (account_code)`
- `UNIQUE KEY uq_wallet_id_unit (id, unit_code)`
- `UNIQUE KEY uq_wallet_owner_type_unit (id, user_id, wallet_type, unit_code)`
- `KEY ix_wallet_type_status (wallet_type, status)`
- `CONSTRAINT fk_wallets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_wallet_owner CHECK ((user_id IS NOT NULL AND account_code IS NULL) OR (user_id IS NULL AND account_code IS NOT NULL))`
- `CONSTRAINT ck_wallet_type CHECK (wallet_type IN ('coins','host_earnings','agency_earnings','platform_treasury'))`
- `CONSTRAINT ck_wallet_status CHECK (status IN ('active','frozen','closed'))`

## `wallet_transactions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `actor_user_id` | `BIGINT UNSIGNED NULL` |
| `actor_admin_user_id` | `BIGINT UNSIGNED NULL` |
| `idempotency_scope` | `VARCHAR(80) NOT NULL` |
| `idempotency_key` | `VARCHAR(128) NOT NULL` |
| `operation_type` | `VARCHAR(32) NOT NULL` |
| `unit_code` | `VARCHAR(12) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `reference_type` | `VARCHAR(32) NULL` |
| `reference_id` | `BIGINT UNSIGNED NULL` |
| `request_hash` | `BINARY(32) NULL` |
| `reversal_of_transaction_id` | `BIGINT UNSIGNED NULL` |
| `metadata` | `JSON NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `posted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_wallet_tx_idempotency (idempotency_scope, idempotency_key)`
- `UNIQUE KEY uq_wallet_tx_reversal (reversal_of_transaction_id)`
- `UNIQUE KEY uq_wallet_tx_id_unit (id, unit_code)`
- `UNIQUE KEY uq_wallet_tx_id_user (id, actor_user_id)`
- `UNIQUE KEY uq_wallet_tx_id_admin (id, actor_admin_user_id)`
- `KEY ix_wallet_tx_actor_time (actor_user_id, created_at)`
- `KEY ix_wallet_tx_reference (reference_type, reference_id)`
- `CONSTRAINT fk_wallet_tx_actor_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_wallet_tx_actor_admin FOREIGN KEY (actor_admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_wallet_tx_reversal FOREIGN KEY (reversal_of_transaction_id) REFERENCES wallet_transactions(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_wallet_tx_actor CHECK ((actor_user_id IS NOT NULL AND actor_admin_user_id IS NULL) OR (actor_user_id IS NULL AND actor_admin_user_id IS NOT NULL))`
- `CONSTRAINT ck_wallet_tx_status CHECK (status IN ('pending','posted','failed','reversed'))`

## `wallet_ledger_entries`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_id` | `BIGINT UNSIGNED NOT NULL` |
| `unit_code` | `VARCHAR(12) NOT NULL` |
| `line_number` | `SMALLINT UNSIGNED NOT NULL` |
| `available_delta` | `BIGINT NOT NULL` |
| `held_delta` | `BIGINT NOT NULL DEFAULT 0` |
| `available_balance_after` | `BIGINT UNSIGNED NOT NULL` |
| `held_balance_after` | `BIGINT UNSIGNED NOT NULL` |
| `entry_type` | `VARCHAR(32) NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_wallet_ledger_tx_line (wallet_transaction_id, line_number)`
- `KEY ix_wallet_ledger_wallet_page (wallet_id, id)`
- `KEY ix_wallet_ledger_wallet_time (wallet_id, created_at)`
- `CONSTRAINT fk_wallet_ledger_tx_unit FOREIGN KEY (wallet_transaction_id, unit_code) REFERENCES wallet_transactions(id, unit_code) ON DELETE RESTRICT`
- `CONSTRAINT fk_wallet_ledger_wallet_unit FOREIGN KEY (wallet_id, unit_code) REFERENCES wallets(id, unit_code) ON DELETE RESTRICT`
- `CONSTRAINT ck_wallet_ledger_nonzero CHECK (available_delta <> 0 OR held_delta <> 0)`

## `coin_packages`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `code` | `VARCHAR(48) NOT NULL` |
| `display_name` | `VARCHAR(100) NOT NULL` |
| `coin_amount` | `BIGINT UNSIGNED NOT NULL` |
| `bonus_coin_amount` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `price_amount` | `DECIMAL(12,2) NOT NULL` |
| `currency_code` | `CHAR(3) NOT NULL` |
| `store_product_id` | `VARCHAR(191) NULL` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `available_from` | `TIMESTAMP(6) NULL` |
| `available_until` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_coin_packages_code (code)`
- `UNIQUE KEY uq_coin_packages_store_product (store_product_id)`
- `KEY ix_coin_packages_active (is_active, sort_order)`
- `CONSTRAINT ck_coin_package_amount CHECK (coin_amount > 0 AND price_amount >= 0)`

## `recharge_orders`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `coin_package_id` | `BIGINT UNSIGNED NULL` |
| `public_order_id` | `CHAR(26) NOT NULL` |
| `idempotency_key` | `VARCHAR(128) NOT NULL` |
| `coin_amount` | `BIGINT UNSIGNED NOT NULL` |
| `bonus_coin_amount` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `price_amount` | `DECIMAL(12,2) NOT NULL` |
| `currency_code` | `CHAR(3) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'created'` |
| `expires_at` | `TIMESTAMP(6) NULL` |
| `paid_at` | `TIMESTAMP(6) NULL` |
| `fulfilled_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_recharge_public (public_order_id)`
- `UNIQUE KEY uq_recharge_user_idem (user_id, idempotency_key)`
- `KEY ix_recharge_user_time (user_id, created_at)`
- `KEY ix_recharge_status_time (status, created_at)`
- `CONSTRAINT fk_recharge_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_recharge_package FOREIGN KEY (coin_package_id) REFERENCES coin_packages(id) ON DELETE SET NULL`
- `CONSTRAINT ck_recharge_status CHECK (status IN ('created','pending','paid','fulfilled','failed','refunded','expired'))`
- `CONSTRAINT ck_recharge_amount CHECK (coin_amount > 0 AND price_amount >= 0)`

## `payment_transactions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `recharge_order_id` | `BIGINT UNSIGNED NOT NULL` |
| `provider` | `VARCHAR(32) NOT NULL` |
| `provider_transaction_id` | `VARCHAR(191) NULL` |
| `provider_order_id` | `VARCHAR(191) NULL` |
| `amount` | `DECIMAL(12,2) NOT NULL` |
| `currency_code` | `CHAR(3) NOT NULL` |
| `status` | `VARCHAR(20) NOT NULL DEFAULT 'pending'` |
| `provider_payload` | `JSON NULL` |
| `verified_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_payment_provider_tx (provider, provider_transaction_id)`
- `KEY ix_payment_order (recharge_order_id, created_at)`
- `KEY ix_payment_provider_order (provider, provider_order_id)`
- `CONSTRAINT fk_payment_recharge FOREIGN KEY (recharge_order_id) REFERENCES recharge_orders(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_payment_status CHECK (status IN ('pending','authorized','captured','failed','refunded','disputed'))`
- `CONSTRAINT ck_payment_amount CHECK (amount >= 0)`

## `withdrawal_methods`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `method_type` | `VARCHAR(32) NOT NULL` |
| `provider` | `VARCHAR(64) NOT NULL` |
| `account_holder_name` | `VARCHAR(160) NOT NULL` |
| `account_details_encrypted` | `VARBINARY(2048) NOT NULL` |
| `details_fingerprint` | `BINARY(32) NOT NULL` |
| `is_default` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `verified_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_withdraw_method_fingerprint (user_id, details_fingerprint)`
- `UNIQUE KEY uq_withdraw_method_id_user (id, user_id)`
- `KEY ix_withdraw_methods_user (user_id, status)`
- `CONSTRAINT fk_withdraw_methods_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_withdraw_method_status CHECK (status IN ('pending','verified','rejected','disabled'))`

## `withdrawal_requests`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_id` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_type` | `VARCHAR(24) NOT NULL DEFAULT 'host_earnings'` |
| `unit_code` | `VARCHAR(12) NOT NULL DEFAULT 'COIN'` |
| `withdrawal_method_id` | `BIGINT UNSIGNED NOT NULL` |
| `public_request_id` | `CHAR(26) NOT NULL` |
| `coin_amount` | `BIGINT UNSIGNED NOT NULL` |
| `fiat_amount` | `DECIMAL(14,2) NOT NULL` |
| `currency_code` | `CHAR(3) NOT NULL` |
| `exchange_rate` | `DECIMAL(18,8) NOT NULL` |
| `fee_amount` | `DECIMAL(14,2) NOT NULL DEFAULT 0` |
| `status` | `VARCHAR(20) NOT NULL DEFAULT 'requested'` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `reviewed_by` | `BIGINT UNSIGNED NULL` |
| `review_note` | `VARCHAR(1000) NULL` |
| `requested_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `reviewed_at` | `TIMESTAMP(6) NULL` |
| `paid_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_withdrawal_public (public_request_id)`
- `UNIQUE KEY uq_withdrawal_id_user (id, user_id)`
- `UNIQUE KEY uq_withdrawal_wallet_tx (wallet_transaction_id)`
- `KEY ix_withdrawal_queue (status, requested_at)`
- `KEY ix_withdrawal_user (user_id, created_at)`
- `CONSTRAINT fk_withdrawal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_withdrawal_wallet_owner_kind FOREIGN KEY (wallet_id, user_id, wallet_type, unit_code) REFERENCES wallets(id, user_id, wallet_type, unit_code) ON DELETE RESTRICT`
- `CONSTRAINT fk_withdrawal_method_owner FOREIGN KEY (withdrawal_method_id, user_id) REFERENCES withdrawal_methods(id, user_id) ON DELETE RESTRICT`
- `CONSTRAINT fk_withdrawal_wallet_tx_actor FOREIGN KEY (wallet_transaction_id, user_id) REFERENCES wallet_transactions(id, actor_user_id) ON DELETE RESTRICT`
- `CONSTRAINT fk_withdrawal_reviewer FOREIGN KEY (reviewed_by) REFERENCES admin_users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_withdrawal_status CHECK (status IN ('requested','under_review','approved','rejected','processing','paid','cancelled'))`
- `CONSTRAINT ck_withdrawal_amount CHECK (coin_amount > 0 AND fiat_amount >= 0 AND fee_amount >= 0 AND exchange_rate > 0)`

## `financial_adjustments`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `wallet_id` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `admin_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `adjustment_type` | `VARCHAR(32) NOT NULL` |
| `amount` | `BIGINT UNSIGNED NOT NULL` |
| `direction` | `VARCHAR(8) NOT NULL` |
| `reason` | `VARCHAR(1000) NOT NULL` |
| `case_reference` | `VARCHAR(100) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_adjustment_wallet_tx (wallet_transaction_id)`
- `KEY ix_adjustments_wallet_time (wallet_id, created_at)`
- `KEY ix_adjustments_admin_time (admin_user_id, created_at)`
- `CONSTRAINT fk_adjustment_wallet FOREIGN KEY (wallet_id) REFERENCES wallets(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_adjustment_tx_admin FOREIGN KEY (wallet_transaction_id, admin_user_id) REFERENCES wallet_transactions(id, actor_admin_user_id) ON DELETE RESTRICT`
- `CONSTRAINT fk_adjustment_admin FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_adjustment_direction CHECK (direction IN ('credit','debit') AND amount > 0)`

## `gift_categories`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(80) NOT NULL` |
| `slug` | `VARCHAR(80) NOT NULL` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_gift_categories_slug (slug)`
- `KEY ix_gift_categories_active (is_active, sort_order)`

## `gift_animations`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(100) NOT NULL` |
| `asset_key` | `VARCHAR(1024) NOT NULL` |
| `preview_key` | `VARCHAR(1024) NULL` |
| `duration_ms` | `INT UNSIGNED NULL` |
| `renderer` | `VARCHAR(24) NOT NULL DEFAULT 'lottie'` |
| `version` | `VARCHAR(32) NOT NULL DEFAULT '1'` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_gift_animations_name (name)`

## `gifts`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `category_id` | `BIGINT UNSIGNED NULL` |
| `animation_id` | `BIGINT UNSIGNED NULL` |
| `code` | `VARCHAR(48) NOT NULL` |
| `name` | `VARCHAR(100) NOT NULL` |
| `icon_url` | `VARCHAR(2048) NOT NULL` |
| `price_coins` | `BIGINT UNSIGNED NOT NULL` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `available_from` | `TIMESTAMP(6) NULL` |
| `available_until` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_gifts_code (code)`
- `KEY ix_gifts_catalog (is_active, category_id, sort_order)`
- `CONSTRAINT fk_gifts_category FOREIGN KEY (category_id) REFERENCES gift_categories(id) ON DELETE SET NULL`
- `CONSTRAINT fk_gifts_animation FOREIGN KEY (animation_id) REFERENCES gift_animations(id) ON DELETE SET NULL`
- `CONSTRAINT ck_gifts_price CHECK (price_coins > 0)`

## `gift_batches`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `sender_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `room_id` | `BIGINT UNSIGNED NULL` |
| `client_batch_id` | `CHAR(36) NULL` |
| `recipient_count` | `SMALLINT UNSIGNED NOT NULL` |
| `total_coin_cost` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_gift_batches_client (sender_user_id, client_batch_id)`
- `KEY ix_gift_batches_room_time (room_id, created_at)`
- `CONSTRAINT fk_gift_batches_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_batches_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE SET NULL`
- `CONSTRAINT ck_gift_batches_values CHECK (recipient_count > 0 AND total_coin_cost > 0)`

## `gift_transactions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `gift_batch_id` | `BIGINT UNSIGNED NULL` |
| `gift_id` | `BIGINT UNSIGNED NOT NULL` |
| `sender_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `receiver_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `room_id` | `BIGINT UNSIGNED NULL` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `quantity` | `INT UNSIGNED NOT NULL` |
| `unit_price_coins` | `BIGINT UNSIGNED NOT NULL` |
| `total_price_coins` | `BIGINT UNSIGNED NOT NULL` |
| `host_earning_coins` | `BIGINT UNSIGNED NOT NULL` |
| `platform_revenue_coins` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_gift_transactions_wallet_tx (wallet_transaction_id)`
- `KEY ix_gift_transactions_room_time (room_id, created_at, id)`
- `KEY ix_gift_transactions_receiver (receiver_user_id, created_at)`
- `KEY ix_gift_transactions_sender (sender_user_id, created_at)`
- `CONSTRAINT fk_gift_tx_batch FOREIGN KEY (gift_batch_id) REFERENCES gift_batches(id) ON DELETE SET NULL`
- `CONSTRAINT fk_gift_tx_gift FOREIGN KEY (gift_id) REFERENCES gifts(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_tx_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_tx_receiver FOREIGN KEY (receiver_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_tx_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE SET NULL`
- `CONSTRAINT fk_gift_tx_wallet_tx_sender FOREIGN KEY (wallet_transaction_id, sender_user_id) REFERENCES wallet_transactions(id, actor_user_id) ON DELETE RESTRICT`
- `CONSTRAINT ck_gift_tx_quantity CHECK (quantity > 0 AND total_price_coins > 0)`
- `CONSTRAINT ck_gift_tx_split CHECK (host_earning_coins + platform_revenue_coins = total_price_coins)`

## `gift_events`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `gift_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `room_id` | `BIGINT UNSIGNED NULL` |
| `recipient_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `animation_id` | `BIGINT UNSIGNED NULL` |
| `event_payload` | `JSON NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_gift_events_room (room_id, id)`
- `CONSTRAINT fk_gift_events_tx FOREIGN KEY (gift_transaction_id) REFERENCES gift_transactions(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_events_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE SET NULL`
- `CONSTRAINT fk_gift_events_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_gift_events_animation FOREIGN KEY (animation_id) REFERENCES gift_animations(id) ON DELETE SET NULL`

## `agencies`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name` | `VARCHAR(120) NOT NULL` |
| `code` | `VARCHAR(48) NOT NULL` |
| `owner_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `country_code` | `CHAR(2) NULL` |
| `contact_email` | `VARCHAR(254) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_agencies_code (code)`
- `KEY ix_agencies_status (status, created_at)`
- `CONSTRAINT fk_agencies_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_agencies_status CHECK (status IN ('pending','active','suspended','closed'))`

## `host_profiles`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `host_status` | `VARCHAR(16) NOT NULL DEFAULT 'applicant'` |
| `revenue_share_bps` | `SMALLINT UNSIGNED NOT NULL DEFAULT 7000` |
| `agency_id` | `BIGINT UNSIGNED NULL` |
| `approved_by` | `BIGINT UNSIGNED NULL` |
| `approved_at` | `TIMESTAMP(6) NULL` |
| `started_at` | `TIMESTAMP(6) NULL` |
| `ended_at` | `TIMESTAMP(6) NULL` |
| `payout_minimum_coins` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id)`
- `KEY ix_host_profiles_status (host_status, agency_id)`
- `CONSTRAINT fk_host_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_profile_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL`
- `CONSTRAINT fk_host_profile_approver FOREIGN KEY (approved_by) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_host_revenue_share CHECK (revenue_share_bps <= 10000)`
- `CONSTRAINT ck_host_status CHECK (host_status IN ('applicant','active','paused','rejected','terminated'))`

## `host_applications`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `requested_agency_id` | `BIGINT UNSIGNED NULL` |
| `legal_name` | `VARCHAR(160) NOT NULL` |
| `country_code` | `CHAR(2) NOT NULL` |
| `application_data` | `JSON NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'submitted'` |
| `reviewed_by` | `BIGINT UNSIGNED NULL` |
| `review_note` | `VARCHAR(1000) NULL` |
| `submitted_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `reviewed_at` | `TIMESTAMP(6) NULL` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_host_applications_queue (status, submitted_at)`
- `KEY ix_host_applications_user (user_id, submitted_at)`
- `CONSTRAINT fk_host_app_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_app_agency FOREIGN KEY (requested_agency_id) REFERENCES agencies(id) ON DELETE SET NULL`
- `CONSTRAINT fk_host_app_reviewer FOREIGN KEY (reviewed_by) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_host_app_status CHECK (status IN ('submitted','under_review','approved','rejected','withdrawn'))`

## `agency_members`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `agency_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `member_role` | `VARCHAR(16) NOT NULL DEFAULT 'host'` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `joined_at` | `TIMESTAMP(6) NULL` |
| `left_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_agency_member (agency_id, user_id)`
- `KEY ix_agency_members_user (user_id, status)`
- `CONSTRAINT fk_agency_members_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_agency_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_agency_member_role CHECK (member_role IN ('owner','manager','host'))`
- `CONSTRAINT ck_agency_member_status CHECK (status IN ('pending','active','rejected','left','removed'))`

## `earnings_periods`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `period_type` | `VARCHAR(16) NOT NULL` |
| `period_start` | `DATE NOT NULL` |
| `period_end` | `DATE NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'open'` |
| `closed_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_earnings_period (period_type, period_start, period_end)`
- `CONSTRAINT ck_earnings_period_type CHECK (period_type IN ('daily','weekly','monthly','custom'))`
- `CONSTRAINT ck_earnings_period_dates CHECK (period_end >= period_start)`
- `CONSTRAINT ck_earnings_period_status CHECK (status IN ('open','closing','closed','paid'))`

## `host_earnings`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `host_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `agency_id` | `BIGINT UNSIGNED NULL` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `source_type` | `VARCHAR(24) NOT NULL` |
| `source_id` | `BIGINT UNSIGNED NOT NULL` |
| `gross_coins` | `BIGINT UNSIGNED NOT NULL` |
| `host_coins` | `BIGINT UNSIGNED NOT NULL` |
| `agency_coins` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `platform_coins` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `earned_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `earnings_period_id` | `BIGINT UNSIGNED NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_host_earnings_tx (wallet_transaction_id)`
- `KEY ix_host_earnings_host_period (host_user_id, earnings_period_id, earned_at)`
- `KEY ix_host_earnings_source (source_type, source_id)`
- `CONSTRAINT fk_host_earnings_host FOREIGN KEY (host_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_earnings_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL`
- `CONSTRAINT fk_host_earnings_tx FOREIGN KEY (wallet_transaction_id) REFERENCES wallet_transactions(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_earnings_period FOREIGN KEY (earnings_period_id) REFERENCES earnings_periods(id) ON DELETE SET NULL`
- `CONSTRAINT ck_host_earnings_split CHECK (host_coins + agency_coins + platform_coins = gross_coins)`

## `agency_commissions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `agency_id` | `BIGINT UNSIGNED NOT NULL` |
| `host_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `host_earning_id` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NOT NULL` |
| `commission_bps` | `SMALLINT UNSIGNED NOT NULL` |
| `amount_coins` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_agency_commission_earning (host_earning_id)`
- `UNIQUE KEY uq_agency_commission_tx (wallet_transaction_id)`
- `KEY ix_agency_commissions_period (agency_id, created_at)`
- `CONSTRAINT fk_agency_commissions_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_agency_commissions_host FOREIGN KEY (host_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_agency_commissions_earning FOREIGN KEY (host_earning_id) REFERENCES host_earnings(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_agency_commissions_tx FOREIGN KEY (wallet_transaction_id) REFERENCES wallet_transactions(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_agency_commission_bps CHECK (commission_bps <= 10000)`

## `host_withdrawals`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `withdrawal_request_id` | `BIGINT UNSIGNED NOT NULL` |
| `host_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `earnings_period_id` | `BIGINT UNSIGNED NULL` |
| `earnings_coins` | `BIGINT UNSIGNED NOT NULL` |
| `settlement_reference` | `VARCHAR(191) NULL` |
| `settled_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_host_withdrawal_request (withdrawal_request_id)`
- `UNIQUE KEY uq_host_withdrawal_settlement (settlement_reference)`
- `KEY ix_host_withdrawals_user (host_user_id, created_at)`
- `CONSTRAINT fk_host_withdrawals_request_owner FOREIGN KEY (withdrawal_request_id, host_user_id) REFERENCES withdrawal_requests(id, user_id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_withdrawals_host FOREIGN KEY (host_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_host_withdrawals_period FOREIGN KEY (earnings_period_id) REFERENCES earnings_periods(id) ON DELETE SET NULL`

## `pk_battles`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'pending'` |
| `duration_seconds` | `INT UNSIGNED NOT NULL` |
| `starts_at` | `TIMESTAMP(6) NULL` |
| `ends_at` | `TIMESTAMP(6) NULL` |
| `winner_user_id` | `BIGINT UNSIGNED NULL` |
| `created_by` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_pk_battles_room (room_id, created_at)`
- `KEY ix_pk_battles_status (status, starts_at)`
- `CONSTRAINT fk_pk_battles_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_pk_battles_winner FOREIGN KEY (winner_user_id) REFERENCES users(id) ON DELETE SET NULL`
- `CONSTRAINT fk_pk_battles_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_pk_battles_status CHECK (status IN ('pending','active','completed','cancelled'))`
- `CONSTRAINT ck_pk_battles_duration CHECK (duration_seconds > 0)`

## `pk_participants`

### Columns

| Column | Definition |
|---|---|
| `battle_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `side_number` | `TINYINT UNSIGNED NOT NULL` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (battle_id, user_id)`
- `KEY ix_pk_participants_room (room_id, user_id)`
- `CONSTRAINT fk_pk_participants_battle FOREIGN KEY (battle_id) REFERENCES pk_battles(id) ON DELETE CASCADE`
- `CONSTRAINT fk_pk_participants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_pk_participants_room FOREIGN KEY (room_id) REFERENCES live_rooms(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_pk_participant_side CHECK (side_number IN (1,2))`

## `pk_scores`

### Columns

| Column | Definition |
|---|---|
| `battle_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `score` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `gift_coin_value` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (battle_id, user_id)`
- `KEY ix_pk_scores_leaderboard (battle_id, score DESC)`
- `CONSTRAINT fk_pk_scores_participant FOREIGN KEY (battle_id, user_id) REFERENCES pk_participants(battle_id, user_id) ON DELETE CASCADE`

## `pk_events`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `battle_id` | `BIGINT UNSIGNED NOT NULL` |
| `actor_user_id` | `BIGINT UNSIGNED NULL` |
| `event_type` | `VARCHAR(32) NOT NULL` |
| `score_delta` | `BIGINT NOT NULL DEFAULT 0` |
| `payload` | `JSON NOT NULL` |
| `occurred_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_pk_events_battle (battle_id, id)`
- `CONSTRAINT fk_pk_events_battle FOREIGN KEY (battle_id) REFERENCES pk_battles(id) ON DELETE CASCADE`
- `CONSTRAINT fk_pk_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL`

## `pk_rewards`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `battle_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `reward_type` | `VARCHAR(24) NOT NULL` |
| `reward_amount` | `BIGINT UNSIGNED NOT NULL` |
| `wallet_transaction_id` | `BIGINT UNSIGNED NULL` |
| `granted_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_pk_reward_type (battle_id, user_id, reward_type)`
- `UNIQUE KEY uq_pk_reward_wallet_tx (wallet_transaction_id)`
- `CONSTRAINT fk_pk_rewards_battle FOREIGN KEY (battle_id) REFERENCES pk_battles(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_pk_rewards_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_pk_rewards_tx FOREIGN KEY (wallet_transaction_id) REFERENCES wallet_transactions(id) ON DELETE RESTRICT`

## `group_rooms`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `owner_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `title` | `VARCHAR(120) NOT NULL` |
| `room_type` | `VARCHAR(16) NOT NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'live'` |
| `provider` | `VARCHAR(16) NOT NULL` |
| `provider_channel_id` | `VARCHAR(191) NOT NULL` |
| `max_participants` | `SMALLINT UNSIGNED NOT NULL DEFAULT 12` |
| `is_public` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `started_at` | `TIMESTAMP(6) NULL` |
| `ended_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_group_provider_channel (provider, provider_channel_id)`
- `KEY ix_group_rooms_discovery (status, is_public, started_at)`
- `KEY ix_group_rooms_owner (owner_user_id, created_at)`
- `CONSTRAINT fk_group_rooms_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_group_room_type CHECK (room_type IN ('audio','video'))`
- `CONSTRAINT ck_group_room_status CHECK (status IN ('live','ended','suspended'))`
- `CONSTRAINT ck_group_room_provider CHECK (provider IN ('agora','livekit'))`
- `CONSTRAINT ck_group_room_capacity CHECK (max_participants > 0)`

## `group_room_participants`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `left_at` | `TIMESTAMP(6) NULL` |
| `microphone_muted` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `camera_enabled` | `BOOLEAN NOT NULL DEFAULT FALSE` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_group_participants_room_active (room_id, left_at, joined_at)`
- `KEY ix_group_participants_user (user_id, joined_at)`
- `CONSTRAINT fk_group_participants_room FOREIGN KEY (room_id) REFERENCES group_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_participants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`

## `group_room_seats`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `seat_number` | `SMALLINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NULL` |
| `microphone_enabled` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `camera_enabled` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `assigned_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id, seat_number)`
- `UNIQUE KEY uq_group_seat_user (room_id, user_id)`
- `CONSTRAINT fk_group_seats_room FOREIGN KEY (room_id) REFERENCES group_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_seats_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL`

## `group_room_roles`

### Columns

| Column | Definition |
|---|---|
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `role` | `VARCHAR(16) NOT NULL` |
| `granted_by` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `expires_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (room_id, user_id, role)`
- `CONSTRAINT fk_group_roles_room FOREIGN KEY (room_id) REFERENCES group_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_roles_granter FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_group_room_role CHECK (role IN ('owner','moderator','speaker','listener'))`

## `group_room_messages`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `sender_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `client_message_id` | `CHAR(36) NULL` |
| `message_type` | `VARCHAR(16) NOT NULL DEFAULT 'text'` |
| `body` | `VARCHAR(2000) NOT NULL` |
| `payload` | `JSON NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_group_message_client (room_id, sender_user_id, client_message_id)`
- `KEY ix_group_messages_page (room_id, id)`
- `CONSTRAINT fk_group_messages_room FOREIGN KEY (room_id) REFERENCES group_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`

## `group_room_events`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `room_id` | `BIGINT UNSIGNED NOT NULL` |
| `actor_user_id` | `BIGINT UNSIGNED NULL` |
| `event_type` | `VARCHAR(40) NOT NULL` |
| `payload` | `JSON NOT NULL` |
| `occurred_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_group_events_room (room_id, id)`
- `CONSTRAINT fk_group_events_room FOREIGN KEY (room_id) REFERENCES group_rooms(id) ON DELETE CASCADE`
- `CONSTRAINT fk_group_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL`

## `notification_preferences`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `push_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `email_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `in_app_enabled` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `quiet_hours` | `JSON NULL` |
| `category_preferences` | `JSON NOT NULL` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id)`
- `CONSTRAINT fk_notification_preferences_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `notifications`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `notification_type` | `VARCHAR(48) NOT NULL` |
| `title` | `VARCHAR(160) NOT NULL` |
| `body` | `VARCHAR(1000) NOT NULL` |
| `payload` | `JSON NULL` |
| `read_at` | `TIMESTAMP(6) NULL` |
| `expires_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_notifications_inbox (user_id, read_at, id)`
- `KEY ix_notifications_expiry (expires_at)`
- `CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `conversations`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `conversation_type` | `VARCHAR(16) NOT NULL DEFAULT 'direct'` |
| `created_by` | `BIGINT UNSIGNED NOT NULL` |
| `last_message_at` | `TIMESTAMP(6) NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_conversations_activity (last_message_at, id)`
- `CONSTRAINT fk_conversations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_conversations_type CHECK (conversation_type IN ('direct','group'))`

## `conversation_participants`

### Columns

| Column | Definition |
|---|---|
| `conversation_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `role` | `VARCHAR(16) NOT NULL DEFAULT 'member'` |
| `joined_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `left_at` | `TIMESTAMP(6) NULL` |
| `muted_until` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (conversation_id, user_id)`
- `KEY ix_conversation_participants_user (user_id, left_at, conversation_id)`
- `CONSTRAINT fk_conversation_participants_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE`
- `CONSTRAINT fk_conversation_participants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`

## `messages`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `conversation_id` | `BIGINT UNSIGNED NOT NULL` |
| `sender_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `client_message_id` | `CHAR(36) NULL` |
| `message_type` | `VARCHAR(16) NOT NULL DEFAULT 'text'` |
| `body` | `TEXT NULL` |
| `reply_to_message_id` | `BIGINT UNSIGNED NULL` |
| `sent_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `edited_at` | `TIMESTAMP(6) NULL` |
| `deleted_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_messages_client_id (conversation_id, sender_user_id, client_message_id)`
- `KEY ix_messages_conversation_page (conversation_id, id)`
- `KEY ix_messages_sender (sender_user_id, sent_at)`
- `CONSTRAINT fk_messages_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE`
- `CONSTRAINT fk_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_messages_reply FOREIGN KEY (reply_to_message_id) REFERENCES messages(id) ON DELETE SET NULL`

## `message_attachments`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `message_id` | `BIGINT UNSIGNED NOT NULL` |
| `media_type` | `VARCHAR(16) NOT NULL` |
| `storage_key` | `VARCHAR(1024) NOT NULL` |
| `mime_type` | `VARCHAR(128) NOT NULL` |
| `byte_size` | `BIGINT UNSIGNED NOT NULL` |
| `duration_ms` | `INT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_message_attachments_message (message_id)`
- `CONSTRAINT fk_message_attachments_message FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE`

## `message_read_receipts`

### Columns

| Column | Definition |
|---|---|
| `message_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `read_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (message_id, user_id)`
- `KEY ix_message_receipts_user (user_id, read_at)`
- `CONSTRAINT fk_message_receipts_message FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE`
- `CONSTRAINT fk_message_receipts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

## `user_levels`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `level_number` | `SMALLINT UNSIGNED NOT NULL` |
| `name` | `VARCHAR(80) NOT NULL` |
| `minimum_experience` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_levels_number (level_number)`
- `KEY ix_user_levels_experience (minimum_experience)`

## `level_rewards`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_level_id` | `BIGINT UNSIGNED NOT NULL` |
| `reward_type` | `VARCHAR(24) NOT NULL` |
| `reward_code` | `VARCHAR(80) NOT NULL` |
| `reward_quantity` | `INT UNSIGNED NOT NULL DEFAULT 1` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_level_reward (user_level_id, reward_type, reward_code)`
- `CONSTRAINT fk_level_rewards_level FOREIGN KEY (user_level_id) REFERENCES user_levels(id) ON DELETE CASCADE`

## `user_experience`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `experience_delta` | `BIGINT UNSIGNED NOT NULL` |
| `source_type` | `VARCHAR(32) NOT NULL` |
| `source_id` | `BIGINT UNSIGNED NULL` |
| `idempotency_key` | `VARCHAR(128) NOT NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_user_experience_idem (user_id, idempotency_key)`
- `KEY ix_user_experience_user_time (user_id, created_at)`
- `CONSTRAINT fk_user_experience_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`

## `badges`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `code` | `VARCHAR(48) NOT NULL` |
| `name` | `VARCHAR(100) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `icon_url` | `VARCHAR(2048) NOT NULL` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_badges_code (code)`

## `user_badges`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `badge_id` | `BIGINT UNSIGNED NOT NULL` |
| `awarded_by` | `BIGINT UNSIGNED NULL` |
| `awarded_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `expires_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id, badge_id)`
- `KEY ix_user_badges_badge (badge_id, awarded_at)`
- `CONSTRAINT fk_user_badges_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_user_badges_badge FOREIGN KEY (badge_id) REFERENCES badges(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_user_badges_awarder FOREIGN KEY (awarded_by) REFERENCES admin_users(id) ON DELETE SET NULL`

## `achievement_definitions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `code` | `VARCHAR(48) NOT NULL` |
| `name` | `VARCHAR(100) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `criteria` | `JSON NOT NULL` |
| `reward` | `JSON NULL` |
| `is_active` | `BOOLEAN NOT NULL DEFAULT TRUE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_achievement_definitions_code (code)`

## `user_achievements`

### Columns

| Column | Definition |
|---|---|
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `achievement_definition_id` | `BIGINT UNSIGNED NOT NULL` |
| `progress` | `BIGINT UNSIGNED NOT NULL DEFAULT 0` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'in_progress'` |
| `completed_at` | `TIMESTAMP(6) NULL` |
| `claimed_at` | `TIMESTAMP(6) NULL` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (user_id, achievement_definition_id)`
- `KEY ix_user_achievements_status (user_id, status)`
- `CONSTRAINT fk_user_achievements_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `CONSTRAINT fk_user_achievements_definition FOREIGN KEY (achievement_definition_id) REFERENCES achievement_definitions(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_user_achievement_status CHECK (status IN ('in_progress','completed','claimed'))`

## `ranking_snapshots`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ranking_type` | `VARCHAR(32) NOT NULL` |
| `period_start` | `TIMESTAMP(6) NOT NULL` |
| `period_end` | `TIMESTAMP(6) NOT NULL` |
| `region_code` | `VARCHAR(12) NOT NULL DEFAULT 'global'` |
| `generated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_ranking_snapshot (ranking_type, period_start, period_end, region_code)`
- `KEY ix_ranking_snapshot_period (period_end, ranking_type)`
- `CONSTRAINT ck_ranking_snapshot_period CHECK (period_end >= period_start)`

## `ranking_entries`

### Columns

| Column | Definition |
|---|---|
| `ranking_snapshot_id` | `BIGINT UNSIGNED NOT NULL` |
| `rank_position` | `INT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `score` | `BIGINT UNSIGNED NOT NULL` |
| `metadata` | `JSON NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (ranking_snapshot_id, rank_position)`
- `UNIQUE KEY uq_ranking_snapshot_user (ranking_snapshot_id, user_id)`
- `KEY ix_ranking_entries_user (user_id, ranking_snapshot_id)`
- `CONSTRAINT fk_ranking_entries_snapshot FOREIGN KEY (ranking_snapshot_id) REFERENCES ranking_snapshots(id) ON DELETE CASCADE`
- `CONSTRAINT fk_ranking_entries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_ranking_position CHECK (rank_position > 0)`

## `admin_activity_logs`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `admin_user_id` | `BIGINT UNSIGNED NULL` |
| `action` | `VARCHAR(80) NOT NULL` |
| `subject_type` | `VARCHAR(32) NULL` |
| `subject_id` | `BIGINT UNSIGNED NULL` |
| `ip_address` | `VARBINARY(16) NULL` |
| `user_agent` | `VARCHAR(512) NULL` |
| `before_data` | `JSON NULL` |
| `after_data` | `JSON NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_admin_activity_admin_time (admin_user_id, created_at)`
- `KEY ix_admin_activity_subject (subject_type, subject_id, created_at)`
- `CONSTRAINT fk_admin_activity_admin FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE SET NULL`

## `system_settings`

### Columns

| Column | Definition |
|---|---|
| `setting_key` | `VARCHAR(120) NOT NULL` |
| `setting_value` | `JSON NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `is_secret` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `updated_by` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (setting_key)`
- `CONSTRAINT fk_system_settings_admin FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE SET NULL`

## `application_settings`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `setting_key` | `VARCHAR(120) NOT NULL` |
| `locale_code` | `VARCHAR(12) NOT NULL DEFAULT '*'` |
| `setting_value` | `JSON NOT NULL` |
| `is_public` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `updated_by` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_application_setting_locale (setting_key, locale_code)`
- `CONSTRAINT fk_application_settings_admin FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE SET NULL`

## `moderation_actions`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `admin_user_id` | `BIGINT UNSIGNED NULL` |
| `report_id` | `BIGINT UNSIGNED NULL` |
| `target_type` | `VARCHAR(32) NOT NULL` |
| `target_id` | `BIGINT UNSIGNED NOT NULL` |
| `action_type` | `VARCHAR(32) NOT NULL` |
| `reason` | `VARCHAR(1000) NOT NULL` |
| `duration_seconds` | `INT UNSIGNED NULL` |
| `metadata` | `JSON NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_moderation_target (target_type, target_id, created_at)`
- `KEY ix_moderation_admin_time (admin_user_id, created_at)`
- `KEY ix_moderation_report (report_id)`
- `CONSTRAINT fk_moderation_admin FOREIGN KEY (admin_user_id) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT fk_moderation_report FOREIGN KEY (report_id) REFERENCES user_reports(id) ON DELETE SET NULL`

## `banners`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `title` | `VARCHAR(160) NOT NULL` |
| `image_url` | `VARCHAR(2048) NOT NULL` |
| `placement` | `VARCHAR(32) NOT NULL DEFAULT 'explore'` |
| `target_url` | `VARCHAR(2048) NULL` |
| `locale_code` | `VARCHAR(12) NOT NULL DEFAULT '*'` |
| `sort_order` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'draft'` |
| `starts_at` | `TIMESTAMP(6) NULL` |
| `ends_at` | `TIMESTAMP(6) NULL` |
| `created_by` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_banners_published (status, locale_code, starts_at, sort_order)`
- `KEY ix_banners_placement_published (placement, status, locale_code, starts_at, sort_order)`
- `CONSTRAINT fk_banners_admin FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_banners_status CHECK (status IN ('draft','published','archived'))`
- `CONSTRAINT ck_banners_dates CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)`

## `announcements`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `title` | `VARCHAR(160) NOT NULL` |
| `body` | `TEXT NOT NULL` |
| `locale_code` | `VARCHAR(12) NOT NULL DEFAULT '*'` |
| `audience` | `JSON NULL` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'draft'` |
| `starts_at` | `TIMESTAMP(6) NULL` |
| `ends_at` | `TIMESTAMP(6) NULL` |
| `created_by` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_announcements_published (status, locale_code, starts_at)`
- `CONSTRAINT fk_announcements_admin FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_announcements_status CHECK (status IN ('draft','published','archived'))`
- `CONSTRAINT ck_announcements_dates CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)`

## `support_tickets`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `public_ticket_id` | `CHAR(26) NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `subject` | `VARCHAR(200) NOT NULL` |
| `category` | `VARCHAR(48) NOT NULL` |
| `priority` | `VARCHAR(12) NOT NULL DEFAULT 'normal'` |
| `status` | `VARCHAR(16) NOT NULL DEFAULT 'open'` |
| `assigned_admin_id` | `BIGINT UNSIGNED NULL` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |
| `updated_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)` |
| `closed_at` | `TIMESTAMP(6) NULL` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_support_ticket_public (public_ticket_id)`
- `KEY ix_support_ticket_queue (status, priority, updated_at)`
- `KEY ix_support_ticket_user (user_id, created_at)`
- `CONSTRAINT fk_support_ticket_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_support_ticket_admin FOREIGN KEY (assigned_admin_id) REFERENCES admin_users(id) ON DELETE SET NULL`
- `CONSTRAINT ck_support_ticket_priority CHECK (priority IN ('low','normal','high','urgent'))`
- `CONSTRAINT ck_support_ticket_status CHECK (status IN ('open','pending','resolved','closed'))`

## `support_messages`

### Columns

| Column | Definition |
|---|---|
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ticket_id` | `BIGINT UNSIGNED NOT NULL` |
| `sender_user_id` | `BIGINT UNSIGNED NULL` |
| `sender_admin_id` | `BIGINT UNSIGNED NULL` |
| `body` | `TEXT NOT NULL` |
| `is_internal_note` | `BOOLEAN NOT NULL DEFAULT FALSE` |
| `created_at` | `TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)` |

### Keys, indexes, and constraints

- `PRIMARY KEY (id)`
- `KEY ix_support_messages_ticket (ticket_id, id)`
- `CONSTRAINT fk_support_messages_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE`
- `CONSTRAINT fk_support_messages_user FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT`
- `CONSTRAINT fk_support_messages_admin FOREIGN KEY (sender_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT`
- `CONSTRAINT ck_support_message_sender CHECK ((sender_user_id IS NOT NULL AND sender_admin_id IS NULL) OR (sender_user_id IS NULL AND sender_admin_id IS NOT NULL))`
