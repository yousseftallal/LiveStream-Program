class AppUser {
  const AppUser({
    required this.id,
    required this.username,
    this.displayName,
    this.avatarUrl,
    this.bio,
    this.countryCode,
    this.region,
    this.city,
  });

  final int id;
  final String username;
  final String? displayName;
  final String? avatarUrl;
  final String? bio;
  final String? countryCode;
  final String? region;
  final String? city;

  String get label =>
      (displayName?.trim().isNotEmpty ?? false) ? displayName! : username;

  factory AppUser.fromJson(Map<String, dynamic> json) => AppUser(
    id: _asInt(json['id']),
    username: json['username']?.toString() ?? '',
    displayName: json['display_name']?.toString(),
    avatarUrl: json['avatar_url']?.toString(),
    bio: json['bio']?.toString(),
    countryCode: json['country_code']?.toString(),
    region: json['region']?.toString(),
    city: json['city']?.toString(),
  );
}

int _asInt(dynamic value) => value is int ? value : int.tryParse('$value') ?? 0;

class AppSession {
  const AppSession({required this.user, required this.token});

  final AppUser user;
  final String token;
}
