<?php

namespace App\Models;

use App\Mail\AbandonedBoardWarning;
use App\Services\TelegramNotifier;
use App\Support\MailBudget;
use App\Support\OperatorSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Workspace extends Model
{
    protected $fillable = ['name', 'slug', 'owner_secret_hash', 'upload_passphrase'];

    protected $hidden = ['owner_secret_hash', 'recovery_email'];

    protected $casts = [
        // Encrypted at rest: a leaked DB/backup must not expose emails.
        'recovery_email' => 'encrypted',
        'last_accessed_at' => 'datetime',
        'operator_note_at' => 'datetime',
        'operator_note_seen_at' => 'datetime',
        'abandon_warned_at' => 'datetime',
        'archived_at' => 'datetime',
        'uploads_owner_only' => 'boolean',
    ];

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function materials(): HasManyThrough
    {
        return $this->hasManyThrough(Material::class, Course::class);
    }

    // Rows first, in one transaction, then files: a failure part way leaves
    // at worst an unreferenced file, never a row whose download is gone.
    public function purge(): void
    {
        $courseIds = Course::withoutGlobalScopes()->where('workspace_id', $this->id)->pluck('id');

        $paths = DB::transaction(function () use ($courseIds) {
            $paths = Material::whereIn('course_id', $courseIds)->pluck('stored_path');
            Material::whereIn('course_id', $courseIds)->delete();
            Course::withoutGlobalScopes()->whereIn('id', $courseIds)->delete();
            DB::table('board_visit_days')->where('workspace_id', $this->id)->delete();
            $this->delete();

            return $paths;
        });

        $paths->each(fn ($path) => Storage::disk('local')->delete($path));
    }

    /** A board with nothing on it, unopened this long (by a person), is removed. */
    public const ABANDONED_AFTER_DAYS = 30;

    /** Longer when courses are set up: someone did that work, perhaps for next semester. */
    public const ABANDONED_WITH_COURSES_AFTER_DAYS = 90;

    /** Owners with a recovery email are warned this long before. */
    public const ABANDON_WARNING_DAYS = 7;

    /** When this board was last opened by a person, or made if never. */
    public function lastActiveAt(): Carbon
    {
        return $this->last_accessed_at ?? $this->created_at;
    }

    /** How long this board is kept without a file. */
    public function abandonedAfterDays(): int
    {
        // Unscoped: with another board current, this one's courses would count as none.
        $courses = $this->courses_count
            ?? Course::withoutWorkspaceScope()->where('workspace_id', $this->id)->count();

        return $courses > 0 ? self::ABANDONED_WITH_COURSES_AFTER_DAYS : self::ABANDONED_AFTER_DAYS;
    }

    public function removalDueAt(): Carbon
    {
        $due = $this->lastActiveAt()->copy()->addDays($this->abandonedAfterDays());
        if ($this->abandon_warned_at) {
            $due = $due->max($this->abandon_warned_at->copy()->addDays(self::ABANDON_WARNING_DAYS));
        }

        return $due;
    }

    public static function pruneAbandoned(): array
    {
        $mailOn = ! in_array(config('mail.default'), ['log', 'array', null], true);
        $warnFrom = now()->subDays(self::ABANDONED_AFTER_DAYS - self::ABANDON_WARNING_DAYS);
        $removed = [];
        $warned = 0;

        self::removable()
            ->whereRaw('COALESCE(last_accessed_at, created_at) < ?', [$warnFrom])
            ->each(function (self $board) use ($mailOn, &$removed, &$warned) {
                try {
                    self::pruneOne($board, $mailOn, $removed, $warned);
                } catch (\Throwable $e) {
                    // One board that can't be read or purged mustn't stop the rest.
                    report($e);
                }
            });

        if ($removed !== []) {
            dispatch(fn () => app(TelegramNotifier::class)->notifyAbandonedRemoved($removed))->afterResponse();
        }

        return [count($removed), $warned];
    }

    private static function removable(): Builder
    {
        return static::query()
            ->whereDoesntHave('materials')
            ->whereNull('archived_at'); // kept on purpose, however quiet
    }

    /** @param  array<int, string>  $removed  names of the boards removed so far */
    private static function pruneOne(self $listed, bool $mailOn, array &$removed, int &$warned): void
    {
        // The list is minutes old by the last board on a slow mail day: look again.
        $board = self::removable()->find($listed->id);
        if ($board === null || $board->removalDueAt()->subDays(self::ABANDON_WARNING_DAYS)->isFuture()) {
            return;
        }

        // Warn first, once, where there is someone to warn.
        if ($mailOn && filled($board->recovery_email) && ! $board->abandon_warned_at) {
            // Over the mail budget the warning waits for a later run, and the
            // board with it: none is removed without its warning.
            if (! MailBudget::take($board->recovery_email)) {
                return;
            }
            try {
                Mail::to($board->recovery_email)->send(new AbandonedBoardWarning(
                    $board->name,
                    route('courses.index', ['workspace' => $board->slug]),
                    self::ABANDON_WARNING_DAYS,
                ));
                $board->forceFill(['abandon_warned_at' => now()])->saveQuietly();
                $warned++;
            } catch (\Throwable $e) {
                Log::warning('Abandoned-board warning failed', ['workspace' => $board->id]);
            }

            return;
        }

        // Checked and deleted in one transaction, so a file can't land in between.
        // If one is being saved right then, this fails and tries again tomorrow.
        $gone = DB::transaction(function () use ($board) {
            $current = self::removable()->find($board->id);
            if ($current === null || $current->removalDueAt()->isFuture()) {
                return false;
            }
            $current->purge();

            return true;
        });

        if ($gone) {
            $removed[] = $board->name;
        }
    }

    /**
     * Once a day, from whichever request comes first (there's no scheduler
     * process). It runs after that response is sent, so a slow mail server or
     * a failure never costs the person their page, and a failure lets the
     * next request try again instead of waiting a day.
     */
    public static function pruneAbandonedDaily(): void
    {
        if (! Cache::add('prune_abandoned_boards', true, now()->addDay())) {
            return;
        }

        dispatch(function () {
            try {
                static::pruneAbandoned();
                DB::table('board_visit_days')
                    ->where('day', '<', now()->subDays(self::VISIT_DAYS_KEPT)->toDateString())
                    ->delete();
                static::pruneOperatorUndoCopies();
                // The database cache only drops an expired row when that key is
                // read again; rate-limit keys for one-off visitors never are.
                DB::table('cache')->where('expiration', '<', time())->delete();
            } catch (\Throwable $e) {
                Cache::forget('prune_abandoned_boards');
                report($e);
            }
        })->afterResponse();
    }

    /** Copies kept for the operator's Undo outlive it when the session lapses before the next action. */
    public static function pruneOperatorUndoCopies(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files('operator-undo') as $path) {
            if ($disk->lastModified($path) < now()->subDay()->getTimestamp()) {
                $disk->delete($path);
            }
        }
    }

    public static function provision(string $name): array
    {
        $secret = Str::random(40);

        $workspace = static::create([
            'name' => trim($name),
            'slug' => static::uniqueSlug($name),
            'owner_secret_hash' => Hash::make($secret),
        ]);

        return [$workspace, $secret];
    }

    /** Timing-safe owner check. */
    public function verifyOwner(?string $given): bool
    {
        return is_string($given) && $given !== ''
            && Hash::check($given, $this->owner_secret_hash);
    }

    public function setUploadPassphraseAttribute(?string $value): void
    {
        $value = is_string($value) ? trim($value) : null;

        $this->attributes['upload_passphrase'] = blank($value)
            ? null
            : (Hash::isHashed($value) ? $value : Hash::make($value));
    }

    public function uploadPassphraseMatches(?string $given): bool
    {
        if (blank($this->upload_passphrase) || ! is_string($given) || $given === '') {
            return false;
        }

        if (Hash::isHashed($this->upload_passphrase)) {
            return Hash::check($given, $this->upload_passphrase);
        }

        // Legacy plaintext rows are accepted once, then upgraded in place.
        if (hash_equals($this->upload_passphrase, $given)) {
            $this->upload_passphrase = $given;
            $this->save();

            return true;
        }

        return false;
    }

    public function setRecoveryEmail(?string $email): void
    {
        $email = $email !== null ? mb_strtolower(trim($email)) : null;
        $this->recovery_email = ($email === null || $email === '') ? null : $email;
        $this->save();
    }

    public function recoveryEmailMatches(?string $given): bool
    {
        if (blank($this->recovery_email) || ! is_string($given) || $given === '') {
            return false;
        }

        return hash_equals($this->recovery_email, mb_strtolower(trim($given)));
    }

    public function draftOwnerSecretRotation(): array
    {
        $secret = Str::random(40);

        return [$secret, Hash::make($secret)];
    }

    /** Visitor days needed in the last 30 for a board to count as used (the ambassador reward). */
    public const USED_MIN_DAYS = 3;

    /** How far back visitor days are kept: the reward window, with room to spare. */
    public const VISIT_DAYS_KEPT = 90;

    public function touchAccess(): void
    {
        $this->noteVisitor();

        if ($this->last_accessed_at?->gt(now()->subHour())) {
            return;
        }

        $this->last_accessed_at = now();
        // Opened again: any "about to be removed" warning no longer applies.
        $this->abandon_warned_at = null;

        $this->timestamps = false;
        $this->saveQuietly();
        $this->timestamps = true;
    }

    /**
     * Marks today as a day someone other than the owner used this board.
     * The owner's own visits still keep it from being removed (touchAccess),
     * but never count it as used by the class.
     */
    private function noteVisitor(): void
    {
        // The operator checking boards is not the class using them.
        if ($this->sessionIsOwner() || OperatorSession::isActive()) {
            return;
        }

        $today = now()->toDateString();
        $seen = "ws_seen_{$this->id}";
        if (session($seen) === $today) {
            return;
        }

        DB::table('board_visit_days')->insertOrIgnore(['workspace_id' => $this->id, 'day' => $today]);
        session([$seen => $today]);
    }

    /** Slug from the name, with a numeric suffix if it collides. */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'board', 60, '');
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $reserved = static::reservedSlugs();
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $slug = "{$base}-{$code}";
        } while (in_array($slug, $reserved, true) || static::where('slug', $slug)->exists());

        return $slug;
    }

    private static function reservedSlugs(): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => explode('/', $route->uri())[0])
            ->reject(fn ($segment) => $segment === '' || str_starts_with($segment, '{'))
            ->unique()
            ->values()
            ->all();
    }

    /** Per-workspace session keys so unlocking one never unlocks another. */
    public function ownerSessionKey(): string
    {
        return "ws_owner_{$this->id}";
    }

    public function ownerSessionValue(): string
    {
        return hash('sha256', 'owner|'.$this->owner_secret_hash);
    }

    /** Whether this session holds owner access under the current secret. */
    public function sessionIsOwner(): bool
    {
        $held = session($this->ownerSessionKey());

        return is_string($held) && hash_equals($this->ownerSessionValue(), $held);
    }

    public function uploadUnlockKey(): string
    {
        return "ws_upload_ok_{$this->id}";
    }

    public function storageBytes(): int
    {
        return (int) Material::query()
            ->whereIn('course_id', $this->courses()->select('id'))
            ->sum('file_size');
    }

    /** Bytes remaining before this workspace hits its soft cap (>= 0). */
    public function storageRemaining(): int
    {
        return max(0, (int) config('noteshare.workspace_storage_bytes') - $this->storageBytes());
    }

    public function storageFull(): bool
    {
        return $this->storageRemaining() <= 0;
    }

    /** Files this workspace can still accept before its count cap (>= 0). */
    public function filesRemaining(): int
    {
        return max(0, (int) config('noteshare.workspace_max_files') - $this->materials()->count());
    }
}
