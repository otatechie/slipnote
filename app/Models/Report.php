<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Report extends Model
{
    // Only created_at; reports are immutable once filed.
    public const UPDATED_AT = null;

    protected $fillable = ['material_id', 'reason', 'reporter_ip'];

    /**
     * The reasons the report form offers (REPORT_REASONS in CoursePage.vue),
     * spelled exactly as it sends them. A note can follow after " — ".
     */
    public const REASONS = [
        'Not my notes / wrong file',
        "Copyright — shouldn't be shared",
        'Inappropriate or offensive',
        'Spam',
        'Other',
    ];

    /** [the reason picked, the note typed]; either can be null. */
    public static function splitReason(?string $reason): array
    {
        foreach (self::REASONS as $label) {
            if ($reason === $label) {
                return [$label, null];
            }
            if (str_starts_with((string) $reason, $label.' — ')) {
                return [$label, substr($reason, strlen($label.' — '))];
            }
        }

        return [null, $reason];
    }

    /** The reason as the operator needs it: the form's longer wording is for students. */
    public static function shortLabel(?string $label, ?string $note): ?string
    {
        return match (true) {
            $label === "Copyright — shouldn't be shared" => 'Copyright',
            // The note says what it is; "Other" in front of it says nothing.
            $label === 'Other' && filled($note) => null,
            default => $label,
        };
    }

    /**
     * Whether a file first reported then has waited longer than the review time
     * the site promises (TAKEDOWN_TURNAROUND, free text such as "3 working
     * days"). Wording it can't read never counts as late.
     */
    public static function overdueSince(Carbon $firstReported): bool
    {
        if (! preg_match('/^(\d+)\s+(working day|business day|day|hour|week)s?$/i', trim((string) config('noteshare.takedown_turnaround')), $m)) {
            return false;
        }

        $due = match (strtolower($m[2])) {
            'working day', 'business day' => $firstReported->copy()->addWeekdays((int) $m[1]),
            'day' => $firstReported->copy()->addDays((int) $m[1]),
            'hour' => $firstReported->copy()->addHours((int) $m[1]),
            'week' => $firstReported->copy()->addWeeks((int) $m[1]),
        };

        return $due->isPast();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
