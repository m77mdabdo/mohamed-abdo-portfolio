<?php

namespace App\Ads\Tracking;

/**
 * Advertising and analytics platforms the site can report to. Each platform declares the format of its ID
 * (validated, so nothing but an ID ever reaches the page), its standard lead events and the hosts its script
 * needs in the Content-Security-Policy. Media buyers never paste script code.
 */
enum Platform: string
{
    case Meta = 'meta';
    case Ga4 = 'ga4';
    case GoogleAds = 'google_ads';
    case Gtm = 'gtm';
    case TikTok = 'tiktok';
    case Snapchat = 'snapchat';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Meta (Facebook / Instagram) Pixel',
            self::Ga4 => 'Google Analytics 4',
            self::GoogleAds => 'Google Ads',
            self::Gtm => 'Google Tag Manager',
            self::TikTok => 'TikTok Pixel',
            self::Snapchat => 'Snapchat Pixel',
        };
    }

    /** Name of the ID field and its pattern. */
    public function idPattern(): string
    {
        return match ($this) {
            self::Meta => '/^\d{8,20}$/',
            self::Ga4 => '/^G-[A-Z0-9]{4,15}$/',
            self::GoogleAds => '/^AW-\d{6,15}$/',
            self::Gtm => '/^GTM-[A-Z0-9]{4,12}$/',
            self::TikTok => '/^[A-Z0-9]{15,25}$/',
            self::Snapchat => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
        };
    }

    public function idExample(): string
    {
        return match ($this) {
            self::Meta => '123456789012345',
            self::Ga4 => 'G-AB12CD34EF',
            self::GoogleAds => 'AW-123456789',
            self::Gtm => 'GTM-AB12CDE',
            self::TikTok => 'C1A2B3C4D5E6F7G8H9I0',
            self::Snapchat => '1a2b3c4d-1a2b-1a2b-1a2b-1a2b3c4d5e6f',
        };
    }

    /**
     * Standard events this platform can record when a lead form is sent. GTM receives a dataLayer event and
     * Google Ads a conversion label instead.
     *
     * @return array<string, string>
     */
    public function leadEvents(): array
    {
        return match ($this) {
            self::Meta => ['Lead' => 'Lead', 'Contact' => 'Contact', 'CompleteRegistration' => 'CompleteRegistration', 'SubmitApplication' => 'SubmitApplication', 'Schedule' => 'Schedule'],
            self::Ga4 => ['generate_lead' => 'generate_lead', 'sign_up' => 'sign_up', 'contact' => 'contact'],
            self::TikTok => ['SubmitForm' => 'SubmitForm', 'Contact' => 'Contact', 'CompleteRegistration' => 'CompleteRegistration'],
            self::Snapchat => ['SIGN_UP' => 'SIGN_UP', 'CUSTOM_EVENT_1' => 'CUSTOM_EVENT_1'],
            self::Gtm => ['lead_submitted' => 'lead_submitted'],
            self::GoogleAds => [],
        };
    }

    /** Whether the platform accepts server-side events (sent from Laravel, not the browser). */
    public function hasServerApi(): bool
    {
        return in_array($this, [self::Meta, self::TikTok], true);
    }

    /** @return array<string, array<int, string>> CSP directive => hosts */
    public function csp(): array
    {
        $google = [
            'script-src' => ['https://www.googletagmanager.com'],
            'connect-src' => ['https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com'],
            'img-src' => ['https://www.googletagmanager.com', 'https://*.google-analytics.com'],
        ];

        return match ($this) {
            self::Meta => [
                'script-src' => ['https://connect.facebook.net'],
                'connect-src' => ['https://www.facebook.com', 'https://connect.facebook.net'],
                'img-src' => ['https://www.facebook.com'],
            ],
            self::Ga4 => $google,
            self::Gtm => array_merge_recursive($google, ['frame-src' => ['https://www.googletagmanager.com']]),
            self::GoogleAds => array_merge_recursive($google, [
                'script-src' => ['https://www.googleadservices.com', 'https://googleads.g.doubleclick.net'],
                'connect-src' => ['https://www.google.com', 'https://googleads.g.doubleclick.net', 'https://www.googleadservices.com'],
                'img-src' => ['https://www.google.com', 'https://googleads.g.doubleclick.net', 'https://www.googleadservices.com'],
                'frame-src' => ['https://td.doubleclick.net', 'https://www.googletagmanager.com'],
            ]),
            self::TikTok => [
                'script-src' => ['https://analytics.tiktok.com'],
                'connect-src' => ['https://analytics.tiktok.com'],
                'img-src' => ['https://analytics.tiktok.com'],
            ],
            self::Snapchat => [
                'script-src' => ['https://sc-static.net'],
                'connect-src' => ['https://tr.snapchat.com', 'https://tr-shadow.snapchat.com'],
                'img-src' => ['https://tr.snapchat.com'],
            ],
        };
    }
}
