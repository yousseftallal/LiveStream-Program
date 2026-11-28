# WebSockets and notifications

Laravel Reverb is installed and configured. Private user and live-room channels authorize against the authenticated user, host, or active room participant. Gift events broadcast on `live-room.{roomId}` after a newly posted gift. App notifications are stored using user notification preferences; FCM jobs use encrypted device tokens and FCM HTTP v1 credentials.

Run a queue worker and `php artisan reverb:start` for local integration. Production requires Redis, TLS/reverse-proxy configuration, worker monitoring, and valid Reverb and Firebase credentials. No real Reverb client, FCM service account, or device delivery was available for verification. Online presence, comments, viewer-count broadcasts, PK score events, and group participant events are not all wired yet.
