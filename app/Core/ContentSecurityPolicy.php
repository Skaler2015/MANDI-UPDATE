<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

use MandiUpdate\Services\Seo\SeoSettings;
use Throwable;

/**
 * Builds the public site's Content-Security-Policy from what is actually
 * configured (brief §32).
 *
 * With no analytics or ad IDs set — the default — the policy is strict: this
 * origin plus a per-request nonce covering the JSON-LD and analytics blocks the
 * layout emits. Each configured provider adds only its own hosts. AdSense is
 * the one exception: its tag injects inline script it does not nonce, so ads
 * force `'unsafe-inline'` — and because a browser ignores nonces once
 * `'unsafe-inline'` is present, the nonce is dropped rather than left as
 * decoration.
 *
 * The header must be sent before any output, and after the nonce for this
 * response is settled (a cache hit restores the nonce its HTML was rendered
 * with), which is why the router calls this rather than the front controller.
 */
final class ContentSecurityPolicy
{
    public static function send(Database $db): void
    {
        if (headers_sent()) {
            return;
        }

        $script = ["'self'"];
        $connect = ["'self'"];
        $frame = [];
        $adsEnabled = false;

        try {
            $seo = new SeoSettings($db);

            if ($seo->analyticsId() !== '') {
                $script[] = 'https://www.googletagmanager.com';
                $connect[] = 'https://www.google-analytics.com';
                $connect[] = 'https://www.googletagmanager.com';
            }

            if ($seo->clarityId() !== '') {
                $script[] = 'https://www.clarity.ms';
                $connect[] = 'https://*.clarity.ms';
            }

            if ($seo->adsenseClient() !== '') {
                $adsEnabled = true;
                $script[] = 'https://pagead2.googlesyndication.com';
                $script[] = 'https://googleads.g.doubleclick.net';
                $script[] = 'https://tpc.googlesyndication.com';
                $frame[] = 'https://googleads.g.doubleclick.net';
                $frame[] = 'https://tpc.googlesyndication.com';
            }
        } catch (Throwable $e) {
            // A database problem must not cost the page its security headers.
            Logger::warning('web', 'Could not read SEO settings for the CSP: ' . $e->getMessage());
        }

        $script[] = $adsEnabled ? "'unsafe-inline'" : "'nonce-" . Security::nonce() . "'";

        header(
            "Content-Security-Policy: default-src 'self'; "
            . 'script-src ' . implode(' ', $script) . '; '
            . "style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; "
            . 'connect-src ' . implode(' ', $connect) . '; '
            . ($frame === [] ? "frame-src 'none'; " : 'frame-src ' . implode(' ', $frame) . '; ')
            . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"
        );
    }
}
