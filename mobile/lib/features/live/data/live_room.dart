class LiveRoom {
  const LiveRoom({
    required this.id,
    required this.title,
    required this.status,
    required this.viewerCount,
    this.hostId,
    this.coverUrl,
    this.hostName,
    this.hostAvatar,
    this.hostCountryCode,
  });

  final int id;
  final String title;
  final String status;
  final int viewerCount;
  final int? hostId;
  final String? coverUrl;
  final String? hostName;
  final String? hostAvatar;
  final String? hostCountryCode;

  factory LiveRoom.fromJson(Map<String, dynamic> json) {
    final host = json['host'] is Map<String, dynamic>
        ? json['host'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return LiveRoom(
      id: _int(json['id']),
      title: json['title']?.toString() ?? '',
      status: json['status']?.toString() ?? 'unknown',
      viewerCount: _int(json['current_viewer_count']),
      hostId: host['id'] == null ? null : _int(host['id']),
      coverUrl: _nullableString(json['cover_url']),
      hostName:
          _nullableString(host['display_name']) ??
          _nullableString(host['username']),
      hostAvatar: _nullableString(host['avatar_url']),
      hostCountryCode: _nullableString(host['country_code']),
    );
  }
}

int _int(dynamic value) => value is int ? value : int.tryParse('$value') ?? 0;
String? _nullableString(dynamic value) => value?.toString();
