class ShortVideo {
  const ShortVideo({
    required this.id,
    required this.userId,
    required this.username,
    required this.likeCount,
    required this.commentCount,
    required this.viewCount,
    required this.liked,
    this.description,
    this.playbackUrl,
  });

  final int id;
  final int userId;
  final String username;
  final String? description;
  final int likeCount;
  final int commentCount;
  final int viewCount;
  final bool liked;
  final String? playbackUrl;

  factory ShortVideo.fromJson(Map<String, dynamic> json) {
    final media = json['media'] is List
        ? (json['media'] as List).whereType<Map<String, dynamic>>().toList()
        : const <Map<String, dynamic>>[];
    return ShortVideo(
      id: _int(json['id']),
      userId: _int(json['user_id']),
      username: json['username']?.toString() ?? '',
      description: json['description']?.toString(),
      likeCount: _int(json['like_count']),
      commentCount: _int(json['comment_count']),
      viewCount: _int(json['view_count']),
      liked: json['liked_by_me'] == true,
      playbackUrl: media.isEmpty
          ? null
          : media.first['playback_url']?.toString(),
    );
  }
}

int _int(dynamic value) => value is int ? value : int.tryParse('$value') ?? 0;
