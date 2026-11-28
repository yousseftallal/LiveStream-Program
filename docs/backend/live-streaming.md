# Live streaming

The API supports creating a scheduled room for an approved host, starting and ending the room, joining and leaving with per-session viewer records, and discovering public live rooms by category or host country. Host-only operations are checked server-side. Room titles, visibility, provider mode, participant records, and viewer counts are stored in Phase 01 tables.

`StreamingProvider` abstracts room creation, token generation, room end, and provider mode. Development binds to a mock implementation. LiveKit mode requires API URL/key/secret in server environment variables and issues short-lived JWTs; the mobile client never receives the permanent API secret. Group rooms support create/join/leave, seat requests, host microphone/camera permissions, end, and token refresh.

Not complete: provider webhooks and reconciliation, live-room audience endpoint, mute/kick/ban/moderator APIs for ordinary live rooms, recommendations, client publishing integration, video upload/storage, and real LiveKit acceptance testing. Mock mode does not transmit audio/video. Configure a provider and test token expiry, revocation, reconnects, concurrent lifecycle calls, and network failures before production.
