<?php

namespace App\Support;

use App\Models\Ambassador;
use Illuminate\Http\Request;

/**
 * The ?ref= that brought a visitor, kept in their session rather than in a
 * cookie of its own: nothing more is stored in the browser, and it lasts the
 * visit instead of a month.
 */
class Referral
{
    private const KEY = 'referral';

    public static function read(Request $request): ?string
    {
        $raw = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        return is_string($raw) && preg_match(Ambassador::SLUG_PATTERN, $raw) ? $raw : null;
    }

    /** Keeps a valid ref from the URL. The first one seen stands. */
    public static function capture(Request $request): void
    {
        $ref = $request->query('ref');
        if (! is_string($ref) || ! $request->hasSession()) {
            return;
        }

        $ref = strtolower(trim($ref));
        if (! preg_match(Ambassador::SLUG_PATTERN, $ref) || self::read($request) !== null) {
            return;
        }

        $request->session()->put(self::KEY, $ref);
    }

    public static function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::KEY);
        }
    }
}
