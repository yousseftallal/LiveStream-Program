import '../../auth/data/app_user.dart';

class FeedPost {
  const FeedPost({
    required this.id,
    required this.user,
    required this.text,
    required this.likesCount,
    required this.commentsCount,
    required this.likedByMe,
    this.publishedAt,
    this.media = const [],
  });

  final int id;
  final AppUser user;
  final String? text;
  final int likesCount;
  final int commentsCount;
  final bool likedByMe;
  final DateTime? publishedAt;
  final List<String> media;

  factory FeedPost.fromJson(Map<String, dynamic> json) => FeedPost(
    id: _int(json['id']),
    user: AppUser.fromJson(
      json['user'] is Map<String, dynamic>
          ? json['user'] as Map<String, dynamic>
          : const {},
    ),
    text: json['content_text']?.toString(),
    likesCount: _int(json['likes_count']),
    commentsCount: _int(json['comments_count']),
    likedByMe: json['liked_by_me'] == true,
    publishedAt: DateTime.tryParse(json['published_at']?.toString() ?? ''),
    media: json['media'] is List
        ? (json['media'] as List)
              .whereType<Map<String, dynamic>>()
              .map(
                (item) =>
                    item['url']?.toString() ??
                    item['media_url']?.toString() ??
                    '',
              )
              .where((url) => url.isNotEmpty)
              .toList()
        : const [],
  );
}

int _int(dynamic value) => value is int ? value : int.tryParse('$value') ?? 0;
