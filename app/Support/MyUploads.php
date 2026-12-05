<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The files this browser uploaded, so the uploader can still delete one after
 * leaving the page, from the same phone. Holds each file's manage_token in the
 * encrypted cookie only: the tokens never go into a page, and nobody else's
 * browser has them.
 */
class MyUploads
{
    private const COOKIE = 'my_uploads';

    // Tokens are 40 characters; 25 of them stay well under the 4 KB cookie cap once encrypted.
    private const MAX_ITEMS = 25;

    // Long enough to catch a wrong upload, short enough that a shared lab computer forgets.
    private const TTL_MINUTES = 60 * 24 * 30;

    /** @return list<string> */
    public static function read(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, fn ($t) => is_string($t) && strlen($t) === 40));
    }

    public static function holds(Request $request, ?string $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        foreach (self::read($request) as $mine) {
            if (hash_equals($mine, $token)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $tokens */
    public static function add(Request $request, array $tokens): Cookie
    {
        $list = array_values(array_unique([...$tokens, ...self::read($request)]));

        return self::makeCookie(array_slice($list, 0, self::MAX_ITEMS));
    }

    /** @param  list<string>  $tokens */
    public static function remove(Request $request, array $tokens): Cookie
    {
        return self::makeCookie(array_values(array_diff(self::read($request), $tokens)));
    }

    /** @param  list<string>  $list */
    private static function makeCookie(array $list): Cookie
    {
        return cookie(
            name: self::COOKIE,
            value: json_encode($list),
            minutes: self::TTL_MINUTES,
            path: '/',
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }
}
