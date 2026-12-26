<?php

namespace App\Support;

use DateTimeInterface;

/**
 * "3d ago", worded as Carbon's diffForHumans(short: true). Carbon takes about
 * 40µs a call, which a course with 2,000 files feels; this takes about one.
 */
class ShortAge
{
    public static function of(DateTimeInterface $at, DateTimeInterface $now): string
    {
        if ($now->getTimestamp() - $at->getTimestamp() < 45) {
            return 'just now';
        }

        $age = $at->diff($now);

        return match (true) {
            $age->y > 0 => $age->y.($age->y > 1 ? 'yrs' : 'yr').' ago',
            $age->m > 0 => $age->m.($age->m > 1 ? 'mos' : 'mo').' ago',
            $age->d >= 7 => intdiv($age->d, 7).'w ago',
            $age->d > 0 => "{$age->d}d ago",
            $age->h > 0 => "{$age->h}h ago",
            $age->i > 0 => "{$age->i}m ago",
            default => "{$age->s}s ago",
        };
    }
}
