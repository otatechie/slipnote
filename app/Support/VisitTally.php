<?php

namespace App\Support;

use App\Http\Middleware\ClientIpFromHeader;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitTally
{
    /** Pages worth counting: the front door and the boards themselves. */
    public const ROUTES = ['welcome', 'start', 'courses.index', 'course.show'];

    /** Link-preview fetchers and crawlers, so an unfurl in a WhatsApp group is not a visit. */
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|discord|slack|curl|wget|python|headless|lighthouse|monitor/i';

    /** Referring hosts folded into one name, so google.com.gh and google.com.sa read as one. */
    private const KNOWN_SOURCES = [
        // Specific Google apps before search, so Classroom and Gmail don't look like search results.
        'google_classroom' => '/^classroom\.google\.com$/',
        'gmail' => '/^mail\.google\.com$/',
        'google_docs' => '/^(docs|drive|sites)\.google\.com$/',
        'google' => '/(^|\.)google\.|^com\.google\.android\.googlequicksearchbox$/',
        'bing' => '/(^|\.)bing\.com$/',
        'duckduckgo' => '/(^|\.)duckduckgo\.com$/',
        'chatgpt' => '/(^|\.)(chatgpt\.com|openai\.com)$/',
        'whatsapp' => '/whatsapp/',
        'telegram' => '/(^|\.)(t\.me|telegram\.org)$|telegram/',
        'facebook' => '/(^|\.)(facebook\.com|fb\.com|fb\.me)$|facebook\.katana/',
        'instagram' => '/instagram/',
        'x' => '/(^|\.)(t\.co|twitter\.com|x\.com)$/',
        'linkedin' => '/(^|\.)(linkedin\.com|lnkd\.in)$/',
        'github' => '/(^|\.)github\.com$/',
        // The page a new Edge tab opens on.
        'msn' => '/(^|\.)msn\.com$/',
        'vk' => '/(^|\.)vk\.(com|ru)$/',
    ];

    /** Names whose capitals ucfirst can't guess. */
    private const SOURCE_LABELS = [
        'google_classroom' => 'Google Classroom',
        'gmail' => 'Gmail',
        'google_docs' => 'Google Docs',
        'duckduckgo' => 'DuckDuckGo',
        'chatgpt' => 'ChatGPT',
        'whatsapp' => 'WhatsApp',
        'linkedin' => 'LinkedIn',
        'github' => 'GitHub',
        'msn' => 'MSN',
        'vk' => 'VK',
    ];

    /** "WhatsApp" from "whatsapp"; a plain host such as "moodle.example.edu" stays as it is. */
    public static function sourceLabel(string $source): string
    {
        // Counted before its name was known, so stored as the bare host.
        $source = self::knownSource($source) ?? $source;

        return self::SOURCE_LABELS[$source]
            ?? (isset(self::KNOWN_SOURCES[$source]) || in_array($source, ['direct', 'other', 'ambassador'], true) ? ucfirst($source) : $source);
    }

    /**
     * Sources no person arrives from: a bare IP address (scanners walking the
     * internet, stored as "other"), somebody's test machine, referrer spam.
     * Still counted, so the rule can change; only left out of the Visitors tab.
     */
    public static function looksAutomated(string $source): bool
    {
        return $source === 'other'
            || filter_var($source, FILTER_VALIDATE_IP) !== false
            || (bool) preg_match('/^localhost$|\.(localhost|local|test)$|promoteyoursite/', $source);
    }

    public static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || (bool) preg_match(self::BOT_PATTERN, $agent);
    }

    public static function shouldCount(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! in_array($request->route()?->getName(), self::ROUTES, true)) {
            return false;
        }

        if (self::isBot($request) || ($request->hasSession() && OperatorSession::isActive())) {
            return false;
        }

        // Moving around inside the site is not an arrival.
        $refHost = self::referrerHost($request);

        return $refHost === null || $refHost !== self::normalizeHost($request->getHost());
    }

    public static function record(Request $request): void
    {
        $workspace = $request->route('workspace');

        DB::table('visit_tallies')->upsert(
            [[
                'day' => now()->toDateString(),
                'workspace_id' => $workspace instanceof Workspace ? $workspace->id : 0,
                'country' => self::country($request),
                'source' => self::source($request),
                'arrivals' => 1,
            ]],
            ['day', 'workspace_id', 'country', 'source'],
            ['arrivals' => DB::raw('arrivals + 1')],
        );
    }

    public static function country(Request $request): string
    {
        if (! ClientIpFromHeader::viaTrustedProxy($request)) {
            return '';
        }

        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1'], true) ? $code : '';
    }

    public static function source(Request $request): string
    {
        // An ambassador link says how it was found better than any referrer.
        if (is_string($request->query('ref')) && $request->query('ref') !== '') {
            return 'ambassador';
        }

        $host = self::referrerHost($request);
        if ($host === null) {
            return 'direct';
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return 'other';
        }

        return self::knownSource($host) ?? substr($host, 0, 64);
    }

    private static function knownSource(string $host): ?string
    {
        foreach (self::KNOWN_SOURCES as $name => $pattern) {
            if (preg_match($pattern, $host)) {
                return $name;
            }
        }

        return null;
    }

    private static function referrerHost(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $host = parse_url($referer, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? self::normalizeHost($host) : null;
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
