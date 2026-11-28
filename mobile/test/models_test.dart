import 'package:flutter_test/flutter_test.dart';
import 'package:live_social_app/features/auth/data/app_user.dart';
import 'package:live_social_app/features/feed/data/feed_post.dart';
import 'package:live_social_app/features/live/data/live_room.dart';
import 'package:live_social_app/features/videos/data/short_video.dart';

void main() {
  group('API models', () {
    test(
      'parses the Laravel user resource without requiring optional fields',
      () {
        final user = AppUser.fromJson({'id': '12', 'username': 'aya'});

        expect(user.id, 12);
        expect(user.username, 'aya');
        expect(user.label, 'aya');
        expect(user.avatarUrl, isNull);
      },
    );

    test('parses live room and nested host resource', () {
      final room = LiveRoom.fromJson({
        'id': 9,
        'title': 'جلسة',
        'status': 'live',
        'current_viewer_count': '27',
        'host': {'id': 4, 'username': 'host', 'display_name': 'مضيف'},
      });

      expect(room.hostId, 4);
      expect(room.hostName, 'مضيف');
      expect(room.viewerCount, 27);
    });

    test('parses feed post counts and user details', () {
      final post = FeedPost.fromJson({
        'id': 3,
        'user': {'id': 2, 'username': 'sam', 'display_name': 'سما'},
        'content_text': 'مرحبًا',
        'likes_count': 11,
        'comments_count': '2',
        'liked_by_me': true,
      });

      expect(post.user.label, 'سما');
      expect(post.likesCount, 11);
      expect(post.commentsCount, 2);
      expect(post.likedByMe, isTrue);
    });

    test('parses processed short video media URL', () {
      final video = ShortVideo.fromJson({
        'id': 7,
        'user_id': 4,
        'username': 'host',
        'like_count': 5,
        'comment_count': 1,
        'view_count': 40,
        'liked_by_me': false,
        'media': [
          {'playback_url': 'https://example.test/video.mp4'},
        ],
      });

      expect(video.id, 7);
      expect(video.playbackUrl, 'https://example.test/video.mp4');
      expect(video.viewCount, 40);
    });
  });
}
