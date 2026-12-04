<?php

namespace App\Ads\Tracking;

use App\Models\ActivityLog;
use App\Models\AdSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Reads and saves the tracking setup of the ads dashboard (pixels, consent banner, server-side tokens).
 * Everything is normalised on save: IDs must match their platform's format, events come from fixed lists,
 * so the page only ever receives known values (no free-form script). The public part is cached; saving clears it.
 */
final class TrackingSettings
{
    private const CACHE_KEY = 'ads:tracking';

    /** Secret keys stored encrypted (never sent to the browser). */
    public const SECRETS = ['meta_capi_token', 'tiktok_access_token'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $out = [];
        foreach (Platform::cases() as $p) {
            $out[$p->value] = ['enabled' => false, 'id' => '', 'lead_event' => array_key_first($p->leadEvents()) ?? '', 'lead_label' => '', 'server_enabled' => false, 'test_code' => ''];
        }
        $out['consent'] = [
            'mode' => 'banner',
            'text' => ['ar' => 'نستخدم ملفات تعريف الارتباط لقياس أداء الإعلانات وتحسين تجربتك.', 'en' => 'We use cookies to measure our ads and improve your experience.'],
            'accept' => ['ar' => 'موافق', 'en' => 'Accept'],
            'reject' => ['ar' => 'رفض', 'en' => 'Decline'],
        ];
        $out['track_contact_clicks'] = true;

        return $out;
    }

    /** @var array<string, mixed>|null */
    private ?array $memo = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->memo ??= Cache::rememberForever(self::CACHE_KEY, fn () => array_replace_recursive(self::defaults(), AdSetting::read('tracking')));
    }

    /** @return array{enabled: bool, id: string, lead_event: string, lead_label: string, server_enabled: bool, test_code: string} */
    public function platform(Platform $platform): array
    {
        return $this->all()[$platform->value];
    }

    /** Enabled platforms with a valid ID. @return array<string, array<string, mixed>> */
    public function active(): array
    {
        $out = [];
        foreach (Platform::cases() as $p) {
            $c = $this->platform($p);
            if ($c['enabled'] && preg_match($p->idPattern(), (string) $c['id'])) {
                $out[$p->value] = $c;
            }
        }

        return $out;
    }

    public function anyActive(): bool
    {
        return $this->active() !== [];
    }

    public function consentRequired(): bool
    {
        return ($this->all()['consent']['mode'] ?? 'banner') === 'banner';
    }

    /** What the browser script needs (public IDs and event names only). */
    public function browserConfig(string $locale): array
    {
        $all = $this->all();
        $platforms = [];
        foreach ($this->active() as $key => $c) {
            $platforms[$key] = array_filter([
                'id' => $c['id'],
                'lead' => $c['lead_event'] ?: null,
                'label' => $key === Platform::GoogleAds->value ? ($c['lead_label'] ?: null) : null,
            ]);
        }

        return [
            'platforms' => $platforms,
            'consent' => $this->consentRequired(),
            'contactClicks' => (bool) $all['track_contact_clicks'],
            'locale' => $locale,
        ];
    }

    /** @return array<string, array<int, string>> CSP directive => extra hosts for the enabled platforms */
    public function csp(): array
    {
        $out = [];
        foreach (array_keys($this->active()) as $key) {
            foreach (Platform::from($key)->csp() as $directive => $hosts) {
                $out[$directive] = array_values(array_unique(array_merge($out[$directive] ?? [], $hosts)));
            }
        }

        return $out;
    }

    public function secret(string $name): ?string
    {
        $value = AdSetting::read('tracking_secrets')[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, bool> which secrets are set (for the form; values are never shown again) */
    public function secretsPresent(): array
    {
        $stored = AdSetting::read('tracking_secrets');

        return array_combine(self::SECRETS, array_map(fn ($k) => filled($stored[$k] ?? null), self::SECRETS));
    }

    /**
     * Validates and stores the settings. Empty secret fields keep the stored value; $clearSecrets removes them.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string|null>  $secrets
     * @param  array<int, string>  $clearSecrets
     */
    public function save(array $input, array $secrets = [], array $clearSecrets = [], ?User $by = null): void
    {
        $clean = $this->normalise($input);

        $stored = AdSetting::read('tracking_secrets');
        foreach (self::SECRETS as $name) {
            $value = trim((string) ($secrets[$name] ?? ''));
            if ($value !== '') {
                if (strlen($value) > 1000 || ! preg_match('/^[\x21-\x7E]+$/', $value)) {
                    throw ValidationException::withMessages(["secrets.{$name}" => __('This token contains characters that are not allowed.')]);
                }
                $stored[$name] = $value;
            }
            if (in_array($name, $clearSecrets, true)) {
                unset($stored[$name]);
            }
        }

        AdSetting::write('tracking', $clean, $by?->id);
        AdSetting::write('tracking_secrets', $stored, $by?->id);
        Cache::forget(self::CACHE_KEY);
        $this->memo = null;
        ActivityLog::record('ads_tracking_saved', __('Tracking & pixels'), 'ads:tracking', [
            'enabled' => array_keys(array_filter(array_intersect_key($clean, array_flip(array_column(Platform::cases(), 'value'))), fn ($c) => $c['enabled'])),
        ]);
    }

    /** @return array<string, mixed> */
    public function normalise(array $input): array
    {
        $defaults = self::defaults();
        $errors = [];
        $out = [];
        foreach (Platform::cases() as $p) {
            $in = (array) ($input[$p->value] ?? []);
            $c = $defaults[$p->value];
            $c['enabled'] = (bool) ($in['enabled'] ?? false);
            $c['id'] = strtoupper(trim((string) ($in['id'] ?? '')));
            if ($p === Platform::Snapchat) {
                $c['id'] = strtolower($c['id']);
            }
            if ($c['id'] !== '' && ! preg_match($p->idPattern(), $c['id'])) {
                $errors["{$p->value}.id"] = __('This ID does not look right. Example: :example', ['example' => $p->idExample()]);
            }
            if ($c['enabled'] && $c['id'] === '') {
                $errors["{$p->value}.id"] = __('Enter the ID, or switch this platform off.');
            }
            $event = (string) ($in['lead_event'] ?? '');
            $c['lead_event'] = array_key_exists($event, $p->leadEvents()) ? $event : (array_key_first($p->leadEvents()) ?? '');
            $label = trim((string) ($in['lead_label'] ?? ''));
            if ($label !== '' && ! preg_match('/^[A-Za-z0-9_-]{4,40}$/', $label)) {
                $errors["{$p->value}.lead_label"] = __('The conversion label has letters, numbers, - and _ only.');
            }
            $c['lead_label'] = $p === Platform::GoogleAds ? $label : '';
            $c['server_enabled'] = $p->hasServerApi() && (bool) ($in['server_enabled'] ?? false);
            $test = trim((string) ($in['test_code'] ?? ''));
            if ($test !== '' && ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $test)) {
                $errors["{$p->value}.test_code"] = __('The test code has letters, numbers, - and _ only.');
            }
            $c['test_code'] = $p->hasServerApi() ? $test : '';
            $out[$p->value] = $c;
        }

        $consent = (array) ($input['consent'] ?? []);
        $out['consent'] = ['mode' => ($consent['mode'] ?? 'banner') === 'off' ? 'off' : 'banner'];
        foreach (['text' => 300, 'accept' => 30, 'reject' => 30] as $field => $max) {
            foreach (['ar', 'en'] as $locale) {
                $value = trim(strip_tags((string) ($consent[$field][$locale] ?? '')));
                $out['consent'][$field][$locale] = mb_substr($value !== '' ? $value : $defaults['consent'][$field][$locale], 0, $max);
            }
        }
        $out['track_contact_clicks'] = (bool) ($input['track_contact_clicks'] ?? true);

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }
}
