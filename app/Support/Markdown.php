<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pages as Markdown for agents that ask with Accept: text/markdown, such as
 * one a student hands a board link to. Browsers and Inertia visits get HTML.
 */
class Markdown
{
    public static function wanted(Request $request): bool
    {
        return $request->isMethodSafe()
            && ! $request->header('X-Inertia')
            && $request->prefers(['text/html', 'text/markdown']) === 'text/markdown';
    }

    public static function response(string $markdown): Response
    {
        return response($markdown, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    /**
     * Text someone typed, on one line, as plain words: a file titled
     * "[Open me](https://…)" must not turn into a link.
     */
    public static function escape(string $text): string
    {
        return self::escapeInline(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    public static function escapeInline(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]<>#|])/', '\\\\$1', $text);
    }
}
