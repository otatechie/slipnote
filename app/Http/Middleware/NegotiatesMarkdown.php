<?php

namespace App\Http\Middleware;

use App\Support\HtmlToMarkdown;
use App\Support\Markdown;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Markdown for agents that ask for it (Accept: text/markdown), and a pointer
 * to /llms.txt. Global, not in the web group: Inertia's middleware sets Vary
 * outright, and would drop the Accept added here.
 */
class NegotiatesMarkdown
{
    /** Blade pages, turned into Markdown from their own HTML. */
    private const PAGES = ['welcome', 'about', 'privacy', 'terms', 'lecturers', 'schools'];

    /** Board pages, whose controllers write their own Markdown. */
    private const BOARD_PAGES = ['courses.index', 'course.show'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $route = $request->route()?->getName();
        $page = in_array($route, self::PAGES, true);
        if (! $request->isMethodSafe() || ! ($page || in_array($route, self::BOARD_PAGES, true))) {
            return $response;
        }

        // One address, two forms: a cache must not hand one out for the other.
        $response->setVary('Accept', false);

        if (! $page) {
            return $response;
        }

        $response->headers->set('Link', '</llms.txt>; rel="describedby"', false);

        if (Markdown::wanted($request)
            && $response->isSuccessful()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->setContent((new HtmlToMarkdown)->convert((string) $response->getContent()));
            $response->headers->set('Content-Type', 'text/markdown; charset=UTF-8');
        }

        return $response;
    }
}
