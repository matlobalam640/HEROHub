<?php

namespace App\Services;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class NewsletterTemplateService
{
    /**
     * @return array<string, array{label: string, en: string, fr: string, default_subject_en: string, default_subject_fr: string}>
     */
    public function templates(): array
    {
        return [
            'welcome_back' => [
                'label' => 'Welcome back to HERO (branded renewal)',
                'en' => resource_path('newsletters/welcome-back-en.html'),
                'fr' => resource_path('newsletters/welcome-back-fr.html'),
                'default_subject_en' => 'Welcome back to HERO — stronger than ever, ready to protect you.',
                'default_subject_fr' => 'HERO vous attend — plus fort que jamais, prêt à vous protéger.',
            ],
        ];
    }

    public function loadHtml(string $templateKey, string $locale = 'en'): string
    {
        $templates = $this->templates();
        if (! isset($templates[$templateKey])) {
            throw new \InvalidArgumentException('Unknown newsletter template.');
        }

        $locale = str_starts_with(Str::lower($locale), 'fr') ? 'fr' : 'en';
        $path = $templates[$templateKey][$locale];
        if (! is_readable($path)) {
            throw new \RuntimeException('Newsletter template file missing: '.$path);
        }

        // Keep {{HERO_LOGO_URL}} / {{HALO_LOGO_URL}} placeholders; resolve at preview/send time.
        return (string) file_get_contents($path);
    }

    public function defaultSubject(string $templateKey, string $locale = 'en'): string
    {
        $templates = $this->templates();
        $locale = str_starts_with(Str::lower($locale), 'fr') ? 'fr' : 'en';

        return $templates[$templateKey]['default_subject_'.$locale]
            ?? $templates[$templateKey]['default_subject_en']
            ?? 'HERO newsletter';
    }

    /**
     * Email clients commonly strip data:image URIs. Prefer public HTTPS asset URLs.
     */
    public function absolutizeImages(string $html): string
    {
        $urls = $this->logoUrls();

        $html = str_ireplace(
            ['{{HERO_LOGO_URL}}', '{{HALO_LOGO_URL}}'],
            [$urls['hero'], $urls['halo']],
            $html
        );

        return (string) preg_replace_callback(
            '/<img\b([^>]*?)src=(["\'])data:image\/[^"\']+\2([^>]*)>/i',
            function (array $match) use ($urls): string {
                $before = $match[1];
                $quote = $match[2];
                $after = $match[3];
                $attrs = $before.$after;
                $src = $urls['hero'];

                if (stripos($attrs, 'halo') !== false) {
                    $src = $urls['halo'];
                } elseif (stripos($attrs, 'hero') !== false) {
                    $src = $urls['hero'];
                } else {
                    // Unknown embedded image — leave as-is rather than guess.
                    return $match[0];
                }

                return '<img'.$before.'src='.$quote.e($src).$quote.$after.'>';
            },
            $html
        );
    }

    /**
     * @return array{hero: string, halo: string}
     */
    public function logoUrls(): array
    {
        $hero = trim((string) config('heroportal.newsletter_hero_logo_url', ''));
        $halo = trim((string) config('heroportal.newsletter_halo_logo_url', ''));

        if ($hero === '') {
            $fallback = trim((string) config('heroportal.mail_brand_logo_url', ''));
            $hero = $fallback !== '' ? $fallback : asset('brand/newsletter-hero-logo.png');
        }

        if ($halo === '') {
            $halo = asset('brand/newsletter-halo-logo.png');
        }

        return [
            'hero' => $hero,
            'halo' => $halo,
        ];
    }

    public function injectUnsubscribe(string $html, string $email): string
    {
        $url = URL::temporarySignedRoute(
            'newsletters.unsubscribe',
            now()->addYear(),
            ['email' => Str::lower(trim($email))]
        );

        $linkHtml = '<a href="'.e($url).'" style="color:#64748b;text-decoration:underline;">Unsubscribe</a>';
        $block = '<div style="margin-top:24px;padding-top:16px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;text-align:center;">'
            .'If you no longer wish to receive emails from HERO, '.$linkHtml.'.'
            .'</div>';

        if (stripos($html, '{{unsubscribe_url}}') !== false) {
            return str_ireplace('{{unsubscribe_url}}', e($url), $html);
        }

        if (preg_match('/<\/body>/i', $html)) {
            return preg_replace('/<\/body>/i', $block.'</body>', $html, 1) ?? ($html.$block);
        }

        return $html.$block;
    }
}
