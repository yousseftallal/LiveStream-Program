# Entity relationship diagram

Generated from the foreign-key definitions in the canonical MySQL DDL. All entities and declared columns are included; indexes and check constraints are in [data-dictionary.md](data-dictionary.md).

```mermaid
erDiagram
  users {
    bigint id PK
    varchar_32 username UK
    varchar_254 email UK
    varchar_20 phone_e164 UK
    varchar_255 password_hash
    varchar_24 account_status
    timestamp_6 email_verified_at
    timestamp_6 phone_verified_at
    timestamp_6 last_active_at
    timestamp_6 registered_at
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  user_profiles {
    bigint user_id PK FK
    varchar_80 display_name
    varchar_500 bio
    varchar_2048 avatar_url
    varchar_2048 cover_url
    varchar_24 gender
    date birth_date
    char_2 country_code
    varchar_100 region
    varchar_100 city
    varchar_16 profile_visibility
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  user_settings {
    bigint user_id PK FK
    varchar_12 language_code
    varchar_64 timezone
    json privacy_settings
    json notification_settings
    json playback_settings
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  user_devices {
    bigint id PK
    bigint user_id FK
    char_36 device_uuid
    varchar_16 platform
    varchar_32 app_version
    text push_token_encrypted
    binary_32 push_token_hash UK
    timestamp_6 last_seen_at
    timestamp_6 revoked_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  user_sessions {
    bigint id PK
    bigint user_id FK
    bigint device_id FK
    binary_32 token_hash UK
    varbinary_16 ip_address
    varchar_512 user_agent
    timestamp_6 expires_at
    timestamp_6 revoked_at
    timestamp_6 created_at
  }
  user_social_accounts {
    bigint id PK
    bigint user_id FK
    varchar_32 provider
    varchar_191 provider_user_id
    varchar_254 provider_email
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  verification_codes {
    bigint id PK
    bigint user_id FK
    varchar_254 destination
    varchar_16 channel
    varchar_32 purpose
    binary_32 code_hash
    tinyint attempts
    timestamp_6 expires_at
    timestamp_6 consumed_at
    timestamp_6 created_at
  }
  user_roles {
    bigint id PK
    varchar_64 name
    varchar_64 slug UK
    varchar_255 description
    boolean is_system
    timestamp_6 created_at
  }
  user_role_assignments {
    bigint id PK
    bigint user_id FK
    bigint user_role_id FK
    bigint assigned_by FK
    varchar_16 status
    timestamp_6 assigned_at
    timestamp_6 expires_at
  }
  admin_users {
    bigint id PK
    varchar_120 name
    varchar_254 email UK
    varchar_255 password_hash
    varchar_16 status
    varbinary_512 mfa_secret_encrypted
    timestamp_6 last_login_at
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  admin_roles {
    bigint id PK
    varchar_64 name
    varchar_64 slug UK
    varchar_255 description
    boolean is_system
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  admin_permissions {
    bigint id PK
    varchar_100 name
    varchar_120 slug UK
    varchar_255 description
    timestamp_6 created_at
  }
  admin_user_roles {
    bigint admin_user_id PK FK
    bigint admin_role_id PK FK
    bigint assigned_by FK
    timestamp_6 created_at
  }
  admin_role_permissions {
    bigint admin_role_id PK FK
    bigint admin_permission_id PK FK
    timestamp_6 created_at
  }
  user_followers {
    bigint follower_user_id PK FK
    bigint followed_user_id PK FK
    timestamp_6 created_at
  }
  user_friends {
    bigint id PK
    bigint user_low_id FK
    bigint user_high_id FK
    bigint requested_by FK
    varchar_16 status
    timestamp_6 requested_at
    timestamp_6 responded_at
  }
  user_relationships {
    bigint id PK
    bigint source_user_id FK
    bigint target_user_id FK
    varchar_24 relationship_type
    timestamp_6 created_at
    timestamp_6 expires_at
  }
  user_visitors {
    bigint id PK
    bigint visited_user_id FK
    bigint visitor_user_id FK
    timestamp_6 first_visited_at
    timestamp_6 last_visited_at
    int visit_count
  }
  user_blocks {
    bigint blocker_user_id PK FK
    bigint blocked_user_id PK FK
    varchar_255 reason
    timestamp_6 created_at
  }
  social_posts {
    bigint id PK
    bigint user_id FK
    text content_text
    varchar_16 content_format
    varchar_16 visibility
    varchar_16 status
    varchar_160 location_name
    timestamp_6 published_at
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  post_media {
    bigint id PK
    bigint post_id FK
    varchar_16 media_type
    varchar_1024 storage_key
    varchar_1024 thumbnail_key
    varchar_128 mime_type
    bigint byte_size
    int duration_ms
    smallint width_px
    smallint height_px
    smallint sort_order
    timestamp_6 created_at
  }
  user_likes {
    bigint id PK
    bigint user_id FK
    varchar_24 target_type
    bigint target_id
    timestamp_6 created_at
  }
  user_comments {
    bigint id PK
    bigint profile_user_id FK
    bigint author_user_id FK
    varchar_2000 body
    varchar_16 status
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  post_likes {
    bigint post_id PK FK
    bigint user_id PK FK
    timestamp_6 created_at
  }
  post_comments {
    bigint id PK
    bigint post_id FK
    bigint user_id FK
    bigint parent_comment_id FK
    varchar_2000 body
    varchar_16 status
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  post_shares {
    bigint id PK
    bigint post_id FK
    bigint user_id FK
    varchar_16 share_target
    timestamp_6 created_at
  }
  user_reports {
    bigint id PK
    bigint reporter_user_id FK
    bigint reported_user_id FK
    varchar_24 context_type
    bigint context_id
    varchar_48 reason_code
    varchar_2000 details
    varchar_20 status
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  live_room_categories {
    bigint id PK
    varchar_80 name
    varchar_80 slug UK
    smallint sort_order
    boolean is_active
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  live_rooms {
    bigint id PK
    bigint host_user_id FK
    bigint category_id FK
    varchar_120 title
    varchar_2048 cover_url
    varchar_16 status
    varchar_16 provider
    varchar_191 provider_channel_id
    json provider_metadata
    varchar_16 visibility
    timestamp_6 started_at
    timestamp_6 ended_at
    int peak_viewer_count
    int current_viewer_count
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  live_room_hosts {
    bigint room_id PK FK
    bigint user_id PK FK
    varchar_16 host_role
    timestamp_6 joined_at
    timestamp_6 left_at
  }
  live_room_participants {
    bigint id PK
    bigint room_id FK
    bigint user_id FK
    varchar_16 role
    timestamp_6 joined_at
    timestamp_6 left_at
    json metadata
  }
  live_room_viewers {
    bigint id PK
    bigint room_id FK
    bigint user_id FK
    char_36 session_uuid UK
    timestamp_6 joined_at
    timestamp_6 left_at
    int watch_seconds
    char_2 country_code
  }
  live_room_messages {
    bigint id PK
    bigint room_id FK
    bigint sender_user_id FK
    char_36 client_message_id
    varchar_16 message_type
    varchar_2000 body
    json metadata
    timestamp_6 created_at
    timestamp_6 deleted_at
  }
  live_room_events {
    bigint id PK
    bigint room_id FK
    bigint actor_user_id FK
    varchar_40 event_type
    json payload
    timestamp_6 occurred_at
  }
  live_room_settings {
    bigint room_id PK FK
    boolean chat_enabled
    boolean comments_enabled
    boolean gifts_enabled
    boolean followers_only_chat
    boolean allow_guest_speakers
    json settings
    timestamp_6 updated_at
  }
  live_room_moderators {
    bigint room_id PK FK
    bigint user_id PK FK
    bigint appointed_by FK
    timestamp_6 created_at
  }
  live_room_bans {
    bigint room_id PK FK
    bigint user_id PK FK
    bigint banned_by FK
    varchar_255 reason
    timestamp_6 expires_at
    timestamp_6 created_at
  }
  live_room_statistics {
    bigint id PK
    bigint room_id FK
    timestamp_6 bucket_start
    int viewer_count
    int unique_viewers
    int messages_count
    bigint gifts_coin_value
    bigint watch_seconds
  }
  wallets {
    bigint id PK
    bigint user_id FK
    varchar_64 account_code UK
    varchar_24 wallet_type
    varchar_12 unit_code
    bigint available_balance
    bigint held_balance
    bigint version
    varchar_16 status
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  wallet_transactions {
    bigint id PK
    bigint actor_user_id FK
    bigint actor_admin_user_id FK
    varchar_80 idempotency_scope
    varchar_128 idempotency_key
    varchar_32 operation_type
    varchar_12 unit_code
    varchar_16 status
    varchar_32 reference_type
    bigint reference_id
    binary_32 request_hash
    bigint reversal_of_transaction_id FK UK
    json metadata
    timestamp_6 created_at
    timestamp_6 posted_at
  }
  wallet_ledger_entries {
    bigint id PK
    bigint wallet_transaction_id FK
    bigint wallet_id FK
    varchar_12 unit_code FK
    smallint line_number
    bigint available_delta
    bigint held_delta
    bigint available_balance_after
    bigint held_balance_after
    varchar_32 entry_type
    timestamp_6 created_at
  }
  coin_packages {
    bigint id PK
    varchar_48 code UK
    varchar_100 display_name
    bigint coin_amount
    bigint bonus_coin_amount
    decimal_12_2 price_amount
    char_3 currency_code
    varchar_191 store_product_id UK
    smallint sort_order
    boolean is_active
    timestamp_6 available_from
    timestamp_6 available_until
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  recharge_orders {
    bigint id PK
    bigint user_id FK
    bigint coin_package_id FK
    char_26 public_order_id UK
    varchar_128 idempotency_key
    bigint coin_amount
    bigint bonus_coin_amount
    decimal_12_2 price_amount
    char_3 currency_code
    varchar_16 status
    timestamp_6 expires_at
    timestamp_6 paid_at
    timestamp_6 fulfilled_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  payment_transactions {
    bigint id PK
    bigint recharge_order_id FK
    varchar_32 provider
    varchar_191 provider_transaction_id
    varchar_191 provider_order_id
    decimal_12_2 amount
    char_3 currency_code
    varchar_20 status
    json provider_payload
    timestamp_6 verified_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  withdrawal_methods {
    bigint id PK
    bigint user_id FK
    varchar_32 method_type
    varchar_64 provider
    varchar_160 account_holder_name
    varbinary_2048 account_details_encrypted
    binary_32 details_fingerprint
    boolean is_default
    varchar_16 status
    timestamp_6 verified_at
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  withdrawal_requests {
    bigint id PK
    bigint user_id FK
    bigint wallet_id FK
    varchar_24 wallet_type FK
    varchar_12 unit_code FK
    bigint withdrawal_method_id FK
    char_26 public_request_id UK
    bigint coin_amount
    decimal_14_2 fiat_amount
    char_3 currency_code
    decimal_18_8 exchange_rate
    decimal_14_2 fee_amount
    varchar_20 status
    bigint wallet_transaction_id FK UK
    bigint reviewed_by FK
    varchar_1000 review_note
    timestamp_6 requested_at
    timestamp_6 reviewed_at
    timestamp_6 paid_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  financial_adjustments {
    bigint id PK
    bigint wallet_id FK
    bigint wallet_transaction_id FK UK
    bigint admin_user_id FK
    varchar_32 adjustment_type
    bigint amount
    varchar_8 direction
    varchar_1000 reason
    varchar_100 case_reference
    timestamp_6 created_at
  }
  gift_categories {
    bigint id PK
    varchar_80 name
    varchar_80 slug UK
    smallint sort_order
    boolean is_active
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  gift_animations {
    bigint id PK
    varchar_100 name
    varchar_1024 asset_key
    varchar_1024 preview_key
    int duration_ms
    varchar_24 renderer
    varchar_32 version
    timestamp_6 created_at
  }
  gifts {
    bigint id PK
    bigint category_id FK
    bigint animation_id FK
    varchar_48 code UK
    varchar_100 name
    varchar_2048 icon_url
    bigint price_coins
    boolean is_active
    smallint sort_order
    timestamp_6 available_from
    timestamp_6 available_until
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  gift_batches {
    bigint id PK
    bigint sender_user_id FK
    bigint room_id FK
    char_36 client_batch_id
    smallint recipient_count
    bigint total_coin_cost
    timestamp_6 created_at
  }
  gift_transactions {
    bigint id PK
    bigint gift_batch_id FK
    bigint gift_id FK
    bigint sender_user_id FK
    bigint receiver_user_id FK
    bigint room_id FK
    bigint wallet_transaction_id FK
    int quantity
    bigint unit_price_coins
    bigint total_price_coins
    bigint host_earning_coins
    bigint platform_revenue_coins
    timestamp_6 created_at
  }
  gift_events {
    bigint id PK
    bigint gift_transaction_id FK
    bigint room_id FK
    bigint recipient_user_id FK
    bigint animation_id FK
    json event_payload
    timestamp_6 created_at
  }
  agencies {
    bigint id PK
    varchar_120 name
    varchar_48 code UK
    bigint owner_user_id FK
    varchar_16 status
    char_2 country_code
    varchar_254 contact_email
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  host_profiles {
    bigint user_id PK FK
    varchar_16 host_status
    smallint revenue_share_bps
    bigint agency_id FK
    bigint approved_by FK
    timestamp_6 approved_at
    timestamp_6 started_at
    timestamp_6 ended_at
    bigint payout_minimum_coins
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  host_applications {
    bigint id PK
    bigint user_id FK
    bigint requested_agency_id FK
    varchar_160 legal_name
    char_2 country_code
    json application_data
    varchar_16 status
    bigint reviewed_by FK
    varchar_1000 review_note
    timestamp_6 submitted_at
    timestamp_6 reviewed_at
    timestamp_6 updated_at
  }
  agency_members {
    bigint id PK
    bigint agency_id FK
    bigint user_id FK
    varchar_16 member_role
    varchar_16 status
    timestamp_6 joined_at
    timestamp_6 left_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  earnings_periods {
    bigint id PK
    varchar_16 period_type
    date period_start
    date period_end
    varchar_16 status
    timestamp_6 closed_at
    timestamp_6 created_at
  }
  host_earnings {
    bigint id PK
    bigint host_user_id FK
    bigint agency_id FK
    bigint wallet_transaction_id FK UK
    varchar_24 source_type
    bigint source_id
    bigint gross_coins
    bigint host_coins
    bigint agency_coins
    bigint platform_coins
    timestamp_6 earned_at
    bigint earnings_period_id FK
  }
  agency_commissions {
    bigint id PK
    bigint agency_id FK
    bigint host_user_id FK
    bigint host_earning_id FK UK
    bigint wallet_transaction_id FK UK
    smallint commission_bps
    bigint amount_coins
    timestamp_6 created_at
  }
  host_withdrawals {
    bigint id PK
    bigint withdrawal_request_id FK UK
    bigint host_user_id FK
    bigint earnings_period_id FK
    bigint earnings_coins
    varchar_191 settlement_reference UK
    timestamp_6 settled_at
    timestamp_6 created_at
  }
  pk_battles {
    bigint id PK
    bigint room_id FK
    varchar_16 status
    int duration_seconds
    timestamp_6 starts_at
    timestamp_6 ends_at
    bigint winner_user_id FK
    bigint created_by FK
    timestamp_6 created_at
  }
  pk_participants {
    bigint battle_id PK FK
    bigint user_id PK FK
    bigint room_id FK
    tinyint side_number
    timestamp_6 joined_at
  }
  pk_scores {
    bigint battle_id PK FK
    bigint user_id PK FK
    bigint score
    bigint gift_coin_value
    timestamp_6 updated_at
  }
  pk_events {
    bigint id PK
    bigint battle_id FK
    bigint actor_user_id FK
    varchar_32 event_type
    bigint score_delta
    json payload
    timestamp_6 occurred_at
  }
  pk_rewards {
    bigint id PK
    bigint battle_id FK
    bigint user_id FK
    varchar_24 reward_type
    bigint reward_amount
    bigint wallet_transaction_id FK UK
    timestamp_6 granted_at
    timestamp_6 created_at
  }
  group_rooms {
    bigint id PK
    bigint owner_user_id FK
    varchar_120 title
    varchar_16 room_type
    varchar_16 status
    varchar_16 provider
    varchar_191 provider_channel_id
    smallint max_participants
    boolean is_public
    timestamp_6 started_at
    timestamp_6 ended_at
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  group_room_participants {
    bigint id PK
    bigint room_id FK
    bigint user_id FK
    timestamp_6 joined_at
    timestamp_6 left_at
    boolean microphone_muted
    boolean camera_enabled
  }
  group_room_seats {
    bigint room_id PK FK
    smallint seat_number PK
    bigint user_id FK
    boolean microphone_enabled
    boolean camera_enabled
    timestamp_6 assigned_at
  }
  group_room_roles {
    bigint room_id PK FK
    bigint user_id PK FK
    varchar_16 role PK
    bigint granted_by FK
    timestamp_6 created_at
    timestamp_6 expires_at
  }
  group_room_messages {
    bigint id PK
    bigint room_id FK
    bigint sender_user_id FK
    char_36 client_message_id
    varchar_16 message_type
    varchar_2000 body
    json payload
    timestamp_6 created_at
    timestamp_6 deleted_at
  }
  group_room_events {
    bigint id PK
    bigint room_id FK
    bigint actor_user_id FK
    varchar_40 event_type
    json payload
    timestamp_6 occurred_at
  }
  notification_preferences {
    bigint user_id PK FK
    boolean push_enabled
    boolean email_enabled
    boolean in_app_enabled
    json quiet_hours
    json category_preferences
    timestamp_6 updated_at
  }
  notifications {
    bigint id PK
    bigint user_id FK
    varchar_48 notification_type
    varchar_160 title
    varchar_1000 body
    json payload
    timestamp_6 read_at
    timestamp_6 expires_at
    timestamp_6 created_at
  }
  conversations {
    bigint id PK
    varchar_16 conversation_type
    bigint created_by FK
    timestamp_6 last_message_at
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 deleted_at
  }
  conversation_participants {
    bigint conversation_id PK FK
    bigint user_id PK FK
    varchar_16 role
    timestamp_6 joined_at
    timestamp_6 left_at
    timestamp_6 muted_until
  }
  messages {
    bigint id PK
    bigint conversation_id FK
    bigint sender_user_id FK
    char_36 client_message_id
    varchar_16 message_type
    text body
    bigint reply_to_message_id FK
    timestamp_6 sent_at
    timestamp_6 edited_at
    timestamp_6 deleted_at
  }
  message_attachments {
    bigint id PK
    bigint message_id FK
    varchar_16 media_type
    varchar_1024 storage_key
    varchar_128 mime_type
    bigint byte_size
    int duration_ms
    timestamp_6 created_at
  }
  message_read_receipts {
    bigint message_id PK FK
    bigint user_id PK FK
    timestamp_6 read_at
  }
  user_levels {
    bigint id PK
    smallint level_number UK
    varchar_80 name
    bigint minimum_experience
    timestamp_6 created_at
  }
  level_rewards {
    bigint id PK
    bigint user_level_id FK
    varchar_24 reward_type
    varchar_80 reward_code
    int reward_quantity
    timestamp_6 created_at
  }
  user_experience {
    bigint id PK
    bigint user_id FK
    bigint experience_delta
    varchar_32 source_type
    bigint source_id
    varchar_128 idempotency_key
    timestamp_6 created_at
  }
  badges {
    bigint id PK
    varchar_48 code UK
    varchar_100 name
    varchar_255 description
    varchar_2048 icon_url
    boolean is_active
    timestamp_6 created_at
  }
  user_badges {
    bigint user_id PK FK
    bigint badge_id PK FK
    bigint awarded_by FK
    timestamp_6 awarded_at
    timestamp_6 expires_at
  }
  achievement_definitions {
    bigint id PK
    varchar_48 code UK
    varchar_100 name
    varchar_255 description
    json criteria
    json reward
    boolean is_active
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  user_achievements {
    bigint user_id PK FK
    bigint achievement_definition_id PK FK
    bigint progress
    varchar_16 status
    timestamp_6 completed_at
    timestamp_6 claimed_at
    timestamp_6 updated_at
  }
  ranking_snapshots {
    bigint id PK
    varchar_32 ranking_type
    timestamp_6 period_start
    timestamp_6 period_end
    varchar_12 region_code
    timestamp_6 generated_at
  }
  ranking_entries {
    bigint ranking_snapshot_id PK FK
    int rank_position PK
    bigint user_id FK
    bigint score
    json metadata
  }
  admin_activity_logs {
    bigint id PK
    bigint admin_user_id FK
    varchar_80 action
    varchar_32 subject_type
    bigint subject_id
    varbinary_16 ip_address
    varchar_512 user_agent
    json before_data
    json after_data
    timestamp_6 created_at
  }
  system_settings {
    varchar_120 setting_key PK
    json setting_value
    varchar_255 description
    boolean is_secret
    bigint updated_by FK
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  application_settings {
    bigint id PK
    varchar_120 setting_key
    varchar_12 locale_code
    json setting_value
    boolean is_public
    bigint updated_by FK
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  moderation_actions {
    bigint id PK
    bigint admin_user_id FK
    bigint report_id FK
    varchar_32 target_type
    bigint target_id
    varchar_32 action_type
    varchar_1000 reason
    int duration_seconds
    json metadata
    timestamp_6 created_at
  }
  banners {
    bigint id PK
    varchar_160 title
    varchar_2048 image_url
    varchar_2048 target_url
    varchar_12 locale_code
    smallint sort_order
    varchar_16 status
    timestamp_6 starts_at
    timestamp_6 ends_at
    bigint created_by FK
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  announcements {
    bigint id PK
    varchar_160 title
    text body
    varchar_12 locale_code
    json audience
    varchar_16 status
    timestamp_6 starts_at
    timestamp_6 ends_at
    bigint created_by FK
    timestamp_6 created_at
    timestamp_6 updated_at
  }
  support_tickets {
    bigint id PK
    char_26 public_ticket_id UK
    bigint user_id FK
    varchar_200 subject
    varchar_48 category
    varchar_12 priority
    varchar_16 status
    bigint assigned_admin_id FK
    timestamp_6 created_at
    timestamp_6 updated_at
    timestamp_6 closed_at
  }
  support_messages {
    bigint id PK
    bigint ticket_id FK
    bigint sender_user_id FK
    bigint sender_admin_id FK
    text body
    boolean is_internal_note
    timestamp_6 created_at
  }
  users ||--o| user_profiles : "profiles user"
  users ||--o| user_settings : "settings user"
  users ||--o{ user_devices : "devices user"
  users ||--o{ user_sessions : "sessions user"
  user_devices ||--o{ user_sessions : "sessions device owner"
  users ||--o{ user_social_accounts : "social accounts user"
  users ||--o{ verification_codes : "verification user"
  users ||--o{ user_role_assignments : "user role assignments user"
  user_roles ||--o{ user_role_assignments : "user role assignments role"
  users ||--o{ user_role_assignments : "user role assignments assigner"
  admin_users ||--o{ admin_user_roles : "admin user roles admin"
  admin_roles ||--o{ admin_user_roles : "admin user roles role"
  admin_users ||--o{ admin_user_roles : "admin user roles assigner"
  admin_roles ||--o{ admin_role_permissions : "role permissions role"
  admin_permissions ||--o{ admin_role_permissions : "role permissions permission"
  users ||--o{ user_followers : "followers follower"
  users ||--o{ user_followers : "followers followed"
  users ||--o{ user_friends : "friends low"
  users ||--o{ user_friends : "friends high"
  users ||--o{ user_friends : "friends requester"
  users ||--o{ user_relationships : "relationship source"
  users ||--o{ user_relationships : "relationship target"
  users ||--o{ user_visitors : "visitors visited"
  users ||--o{ user_visitors : "visitors visitor"
  users ||--o{ user_blocks : "blocks blocker"
  users ||--o{ user_blocks : "blocks blocked"
  users ||--o{ social_posts : "posts user"
  social_posts ||--o{ post_media : "post media post"
  users ||--o{ user_likes : "user likes user"
  users ||--o{ user_comments : "user comments profile"
  users ||--o{ user_comments : "user comments author"
  social_posts ||--o{ post_likes : "post likes post"
  users ||--o{ post_likes : "post likes user"
  social_posts ||--o{ post_comments : "post comments post"
  users ||--o{ post_comments : "post comments user"
  post_comments ||--o{ post_comments : "post comments parent"
  social_posts ||--o{ post_shares : "post shares post"
  users ||--o{ post_shares : "post shares user"
  users ||--o{ user_reports : "user reports reporter"
  users ||--o{ user_reports : "user reports target"
  users ||--o{ live_rooms : "live rooms host"
  live_room_categories ||--o{ live_rooms : "live rooms category"
  live_rooms ||--o{ live_room_hosts : "live room hosts room"
  users ||--o{ live_room_hosts : "live room hosts user"
  live_rooms ||--o{ live_room_participants : "live participants room"
  users ||--o{ live_room_participants : "live participants user"
  live_rooms ||--o{ live_room_viewers : "live viewers room"
  users ||--o{ live_room_viewers : "live viewers user"
  live_rooms ||--o{ live_room_messages : "live messages room"
  users ||--o{ live_room_messages : "live messages sender"
  live_rooms ||--o{ live_room_events : "live events room"
  users ||--o{ live_room_events : "live events actor"
  live_rooms ||--o| live_room_settings : "live settings room"
  live_rooms ||--o{ live_room_moderators : "live moderators room"
  users ||--o{ live_room_moderators : "live moderators user"
  users ||--o{ live_room_moderators : "live moderators by"
  live_rooms ||--o{ live_room_bans : "live bans room"
  users ||--o{ live_room_bans : "live bans user"
  users ||--o{ live_room_bans : "live bans by"
  live_rooms ||--o{ live_room_statistics : "live stats room"
  users ||--o{ wallets : "wallets user"
  users ||--o{ wallet_transactions : "wallet tx actor user"
  admin_users ||--o{ wallet_transactions : "wallet tx actor admin"
  wallet_transactions ||--o| wallet_transactions : "wallet tx reversal"
  wallet_transactions ||--o{ wallet_ledger_entries : "wallet ledger tx unit"
  wallets ||--o{ wallet_ledger_entries : "wallet ledger wallet unit"
  users ||--o{ recharge_orders : "recharge user"
  coin_packages ||--o{ recharge_orders : "recharge package"
  recharge_orders ||--o{ payment_transactions : "payment recharge"
  users ||--o{ withdrawal_methods : "withdraw methods user"
  users ||--o{ withdrawal_requests : "withdrawal user"
  wallets ||--o{ withdrawal_requests : "withdrawal wallet owner kind"
  withdrawal_methods ||--o{ withdrawal_requests : "withdrawal method owner"
  wallet_transactions ||--o{ withdrawal_requests : "withdrawal wallet tx actor"
  admin_users ||--o{ withdrawal_requests : "withdrawal reviewer"
  wallets ||--o{ financial_adjustments : "adjustment wallet"
  wallet_transactions ||--o{ financial_adjustments : "adjustment tx admin"
  admin_users ||--o{ financial_adjustments : "adjustment admin"
  gift_categories ||--o{ gifts : "gifts category"
  gift_animations ||--o{ gifts : "gifts animation"
  users ||--o{ gift_batches : "gift batches sender"
  live_rooms ||--o{ gift_batches : "gift batches room"
  gift_batches ||--o{ gift_transactions : "gift tx batch"
  gifts ||--o{ gift_transactions : "gift tx gift"
  users ||--o{ gift_transactions : "gift tx sender"
  users ||--o{ gift_transactions : "gift tx receiver"
  live_rooms ||--o{ gift_transactions : "gift tx room"
  wallet_transactions ||--o{ gift_transactions : "gift tx wallet tx sender"
  gift_transactions ||--o{ gift_events : "gift events tx"
  live_rooms ||--o{ gift_events : "gift events room"
  users ||--o{ gift_events : "gift events recipient"
  gift_animations ||--o{ gift_events : "gift events animation"
  users ||--o{ agencies : "agencies owner"
  users ||--o| host_profiles : "host profile user"
  agencies ||--o{ host_profiles : "host profile agency"
  admin_users ||--o{ host_profiles : "host profile approver"
  users ||--o{ host_applications : "host app user"
  agencies ||--o{ host_applications : "host app agency"
  admin_users ||--o{ host_applications : "host app reviewer"
  agencies ||--o{ agency_members : "agency members agency"
  users ||--o{ agency_members : "agency members user"
  users ||--o{ host_earnings : "host earnings host"
  agencies ||--o{ host_earnings : "host earnings agency"
  wallet_transactions ||--o| host_earnings : "host earnings tx"
  earnings_periods ||--o{ host_earnings : "host earnings period"
  agencies ||--o{ agency_commissions : "agency commissions agency"
  users ||--o{ agency_commissions : "agency commissions host"
  host_earnings ||--o| agency_commissions : "agency commissions earning"
  wallet_transactions ||--o| agency_commissions : "agency commissions tx"
  withdrawal_requests ||--o{ host_withdrawals : "host withdrawals request owner"
  users ||--o{ host_withdrawals : "host withdrawals host"
  earnings_periods ||--o{ host_withdrawals : "host withdrawals period"
  live_rooms ||--o{ pk_battles : "pk battles room"
  users ||--o{ pk_battles : "pk battles winner"
  users ||--o{ pk_battles : "pk battles creator"
  pk_battles ||--o{ pk_participants : "pk participants battle"
  users ||--o{ pk_participants : "pk participants user"
  live_rooms ||--o{ pk_participants : "pk participants room"
  pk_participants ||--o| pk_scores : "pk scores participant"
  pk_battles ||--o{ pk_events : "pk events battle"
  users ||--o{ pk_events : "pk events actor"
  pk_battles ||--o{ pk_rewards : "pk rewards battle"
  users ||--o{ pk_rewards : "pk rewards user"
  wallet_transactions ||--o| pk_rewards : "pk rewards tx"
  users ||--o{ group_rooms : "group rooms owner"
  group_rooms ||--o{ group_room_participants : "group participants room"
  users ||--o{ group_room_participants : "group participants user"
  group_rooms ||--o{ group_room_seats : "group seats room"
  users ||--o{ group_room_seats : "group seats user"
  group_rooms ||--o{ group_room_roles : "group roles room"
  users ||--o{ group_room_roles : "group roles user"
  users ||--o{ group_room_roles : "group roles granter"
  group_rooms ||--o{ group_room_messages : "group messages room"
  users ||--o{ group_room_messages : "group messages sender"
  group_rooms ||--o{ group_room_events : "group events room"
  users ||--o{ group_room_events : "group events actor"
  users ||--o| notification_preferences : "notification preferences user"
  users ||--o{ notifications : "notifications user"
  users ||--o{ conversations : "conversations creator"
  conversations ||--o{ conversation_participants : "conversation participants conversation"
  users ||--o{ conversation_participants : "conversation participants user"
  conversations ||--o{ messages : "messages conversation"
  users ||--o{ messages : "messages sender"
  messages ||--o{ messages : "messages reply"
  messages ||--o{ message_attachments : "message attachments message"
  messages ||--o{ message_read_receipts : "message receipts message"
  users ||--o{ message_read_receipts : "message receipts user"
  user_levels ||--o{ level_rewards : "level rewards level"
  users ||--o{ user_experience : "user experience user"
  users ||--o{ user_badges : "user badges user"
  badges ||--o{ user_badges : "user badges badge"
  admin_users ||--o{ user_badges : "user badges awarder"
  users ||--o{ user_achievements : "user achievements user"
  achievement_definitions ||--o{ user_achievements : "user achievements definition"
  ranking_snapshots ||--o{ ranking_entries : "ranking entries snapshot"
  users ||--o{ ranking_entries : "ranking entries user"
  admin_users ||--o{ admin_activity_logs : "admin activity admin"
  admin_users ||--o{ system_settings : "system settings admin"
  admin_users ||--o{ application_settings : "application settings admin"
  admin_users ||--o{ moderation_actions : "moderation admin"
  user_reports ||--o{ moderation_actions : "moderation report"
  admin_users ||--o{ banners : "banners admin"
  admin_users ||--o{ announcements : "announcements admin"
  users ||--o{ support_tickets : "support ticket user"
  admin_users ||--o{ support_tickets : "support ticket admin"
  support_tickets ||--o{ support_messages : "support messages ticket"
  users ||--o{ support_messages : "support messages user"
  admin_users ||--o{ support_messages : "support messages admin"
```
