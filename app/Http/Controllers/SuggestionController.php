<?php

namespace App\Http\Controllers;

use App\Models\Suggestion;
use App\Services\TelegramNotifier;
use App\Support\ClientKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class SuggestionController extends Controller
{
    public function store(Request $request)
    {
        if (filled($request->input('website'))) {
            return back();
        }

        $rlKey = 'suggestion:'.ClientKey::of($request);
        if (RateLimiter::tooManyAttempts($rlKey, 5)) {
            return back()->withErrors(['message' => 'You\'ve sent a few already. Try again in an hour.']);
        }
        // Bots spread over many addresses each stay under the limit above;
        // this one holds them all, so a flood can't bury real suggestions.
        if (RateLimiter::tooManyAttempts('suggestion:all', 30)) {
            return back()->withErrors(['message' => 'We’ve had a lot of messages just now. Try again in an hour.']);
        }

        $data = $request->validate([
            'message' => 'required|string|min:5|max:1000',
            'reply_to' => 'nullable|string|max:120',
            'page' => 'nullable|string|max:160',
        ], [
            'message.required' => 'Write a line or two first.',
            'message.min' => 'Write a line or two first.',
        ]);

        if (preg_match_all('#https?://#i', $data['message']) > 2) {
            return back()->withErrors(['message' => 'Leave out the web links, please.']);
        }

        $page = filled($data['page'] ?? null) ? strtok(strip_tags($data['page']), '?#') : null;
        if (is_string($page) && ! str_starts_with($page, '/')) {
            $page = null;
        }

        $suggestion = Suggestion::create([
            'message' => strip_tags($data['message']),
            'reply_to' => filled($data['reply_to'] ?? null) ? strip_tags($data['reply_to']) : null,
            // Path only: a query string on a board page can carry ?owner=.
            'page' => $page,
        ]);

        RateLimiter::hit($rlKey, 3600);
        RateLimiter::hit('suggestion:all', 3600);

        dispatch(fn () => app(TelegramNotifier::class)->notifySuggestion($suggestion))->afterResponse();

        return back();
    }
}
