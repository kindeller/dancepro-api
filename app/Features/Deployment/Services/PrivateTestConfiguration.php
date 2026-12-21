<?php

namespace App\Features\Deployment\Services;

final class PrivateTestConfiguration
{
    /** @return list<string> */
    public static function errors(): array
    {
        $errors = [];
        if (config('mail.default') !== 'array' || config('mail.mailers.array.transport') !== 'array') {
            $errors[] = 'Private testing requires MAIL_MAILER=array to prevent outbound email.';
        }

        foreach ([
            'services.google_maps.browser_key' => 'GOOGLE_MAPS_BROWSER_KEY',
            'services.google_maps.server_key' => 'GOOGLE_MAPS_SERVER_KEY',
            'mobile.push.gateway_url' => 'MOBILE_PUSH_GATEWAY_URL',
            'mobile.push.gateway_token' => 'MOBILE_PUSH_GATEWAY_TOKEN',
            'concerts.playback.cloudfront.cookie_domain' => 'CLOUDFRONT_CONCERT_COOKIE_DOMAIN',
        ] as $key => $name) {
            if (filled(config($key))) {
                $errors[] = "{$name} must be empty for private testing.";
            }
        }

        return $errors;
    }
}
