<?php

namespace App\Services;

class FeatureFlags
{
    /** @var array<string, bool> */
    public const DEFAULTS = [
        'gifts' => true,
        'live_rooms' => true,
        'recharge' => true,
        'short_videos' => true,
    ];

    public function __construct(private readonly PlatformSettings $settings) {}

    public function enabled(string $feature): bool
    {
        abort_unless(array_key_exists($feature, self::DEFAULTS), 500, 'Unknown platform feature flag.');
        $stored = $this->settings->get('features.'.$feature);

        return is_bool($stored) ? $stored : self::DEFAULTS[$feature];
    }

    /** @return array<string, bool> */
    public function all(): array
    {
        $flags = [];
        foreach (array_keys(self::DEFAULTS) as $feature) {
            $flags[$feature] = $this->enabled($feature);
        }

        return $flags;
    }
}
