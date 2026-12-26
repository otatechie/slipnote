<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Support\BoardMarkdown;
use App\Support\LastSeen;
use App\Support\Markdown;
use App\Support\RecentWorkspaces;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CoursesController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $this->workspace();

        if ($redirect = $this->redeemOwnerQuery($request, $workspace, route('courses.index', ['workspace' => $workspace->slug]))) {
            return $redirect;
        }

        $search = $this->searchInput($request);
        $sort = $request->input('sort', 'manual');

        $seen = LastSeen::read($request);
        $query = Course::withCount([
            'materials',
            'materials as new_count' => function ($q) use ($seen) {
                $q->where(function ($q) use ($seen) {
                    foreach ($seen as $courseId => $ts) {
                        $q->orWhere(fn ($q) => $q->where('course_id', $courseId)
                            ->where('created_at', '>', date('Y-m-d H:i:s', $ts)));
                    }
                    $q->orWhere(fn ($q) => $q->whereNotIn('course_id', array_keys($seen))
                        ->where('created_at', '>', date('Y-m-d H:i:s', LastSeen::firstLook())));
                });
            },
        ])->withMax('materials', 'created_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $this->whereLikeAny($q, ['code', 'title'], $search);
            });
        }

        match ($sort) {
            'az' => $query->orderBy('code'),
            'active' => $query->orderByRaw('COALESCE(materials_max_created_at, courses.created_at) desc'),
            default => $query->orderBy('position')->orderBy('id'),
        };

        if (Markdown::wanted($request)) {
            return Markdown::response(BoardMarkdown::board($workspace, $query->get()));
        }

        $used = $workspace->storageBytes();
        $cap = (int) config('noteshare.workspace_storage_bytes');
        $isOwner = $this->isOwner();
        if ($isOwner && ($recent = RecentWorkspaces::touch($request, $workspace))) {
            Cookie::queue($recent);
        }
        if ($isOwner && filled($workspace->operator_note) && ! $workspace->operator_note_seen_at) {
            $workspace->forceFill(['operator_note_seen_at' => now()])->saveQuietly();
        }

        return Inertia::render('CoursesPage', [
            'workspace' => ['name' => $workspace->name, 'slug' => $workspace->slug],
            'courses' => $query->get()->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'title' => $c->title,
                'slug' => $c->slug,
                'position' => $c->position,
                'past' => $c->past_at !== null,
                'materials_count' => $c->materials_count,
                'new_count' => $c->new_count,
                'materials_max_created_at' => $c->materials_max_created_at,
            ]),
            'totalCourses' => Course::count(),
            'totalFiles' => $files = $workspace->materials()->count(),
            'isOwner' => $isOwner,
            // Only while there's nothing to keep it for, and only to who can fix that.
            'removedAfterDays' => $isOwner && $files === 0 ? $workspace->abandonedAfterDays() : null,
            'uploadsOwnerOnly' => (bool) $workspace->uploads_owner_only,
            // Owner-only: a message from the operator, and when it was left.
            'operatorNote' => $isOwner && filled($workspace->operator_note)
                ? ['text' => $workspace->operator_note, 'at' => $workspace->operator_note_at?->toIso8601String()]
                : null,
            'recoveryAvailable' => ! in_array(config('mail.default'), ['log', 'array', null], true),
            'needsRecoveryEmail' => $isOwner && blank($workspace->recovery_email),
            'currentRecoveryEmail' => $isOwner ? $workspace->recovery_email : null,
            'storageUsed' => $used,
            'storageCap' => $cap,
            'storagePct' => $cap > 0 ? min(100, (int) round($used / $cap * 100)) : 0,
            'search' => $search,
            'sort' => $sort,
        ]);
    }

    /** A printable A4 poster for a classroom wall: the board's name and a QR code that opens it. */
    public function poster()
    {
        $workspace = $this->workspace();

        return Inertia::render('BoardPoster', [
            'workspace' => ['name' => $workspace->name, 'slug' => $workspace->slug],
            // Printed and pinned up, so from APP_URL like every link, never the Host header.
            'url' => route('courses.index', ['workspace' => $workspace->slug]),
            'uploadsOpen' => ! $workspace->uploads_owner_only,
        ]);
    }

    public function unlock(Request $request)
    {
        $workspace = $this->workspace();

        if ($this->ownerUnlockThrottled($workspace)) {
            return back()->withErrors(['ownerInput' => 'Too many attempts. Try again in a few minutes.']);
        }

        $given = is_string($request->input('ownerInput')) ? trim($request->input('ownerInput')) : '';
        if ($given === '') {
            return back()->withErrors(['ownerInput' => 'Paste your owner link or secret.']);
        }
        if (str_contains($given, 'owner=')) {
            parse_str((string) parse_url($given, PHP_URL_QUERY), $q);
            $given = $q['owner'] ?? $given;
        }

        if ($workspace->verifyOwner($given)) {
            RateLimiter::clear($this->ownerUnlockKey($workspace));
            session()->regenerate(); // anti-fixation on privilege change

            session([$workspace->ownerSessionKey() => $workspace->ownerSessionValue()]);

            return redirect()
                ->route('courses.index', ['workspace' => $workspace->slug])
                ->withCookie(RecentWorkspaces::add($request, $workspace));
        }

        $this->ownerUnlockFailed($workspace);

        return back()->withErrors(['ownerInput' => "That owner secret or link isn't right for this board — check you copied the whole thing."]);
    }

    public function resetOwnerLink(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        [$secret, $hash] = $workspace->draftOwnerSecretRotation();
        $workspace->forceFill(['owner_secret_hash' => $hash])->save();

        session()->regenerate(); // anti-fixation on privilege change
        session([$workspace->ownerSessionKey() => $workspace->ownerSessionValue()]);

        return redirect()
            ->route('start')
            ->with([
                'ownerReset' => true,
                'createdName' => $workspace->name,
                'createdUrl' => route('courses.index', ['workspace' => $workspace->slug]),
                'ownerUrl' => route('courses.index', ['workspace' => $workspace->slug]).'?owner='.$secret,
            ]);
    }

    public function destroy(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $typed = Str::lower(trim((string) $request->input('confirmName', '')));
        if ($typed !== Str::lower(trim($workspace->name))) {
            return back()->withErrors(['confirmName' => 'Type the board\'s name exactly as it appears to delete it.']);
        }

        $name = $workspace->name;
        session()->forget($workspace->ownerSessionKey());
        $workspace->purge();

        return redirect()->route('start')
            ->with('boardDeleted', $name)
            ->withCookie(RecentWorkspaces::remove($request, $workspace->slug));
    }

    /** Who can add files: anyone with the link, or only the owner. */
    public function setUploadAccess(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $data = $request->validate(['ownerOnly' => 'required|boolean']);
        $workspace->forceFill(['uploads_owner_only' => (bool) $data['ownerOnly']])->save();

        return back();
    }

    /** The board's display name. The slug stays, so every shared link keeps working. */
    public function rename(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $request->validate(['boardName' => 'required|string|max:60'], [], ['boardName' => 'board name']);
        $name = trim(strip_tags($request->input('boardName')));
        if (mb_strlen($name) < 2) {
            return back()->withErrors(['boardName' => 'Use at least 2 characters.']);
        }

        $workspace->forceFill(['name' => $name])->save();

        return back()->with('nameSaved', 'Board renamed. Its link stays the same.');
    }

    public function saveRecoveryEmail(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $email = trim($request->input('recoveryEmail', ''));
        if ($email !== '') {
            $request->validate(['recoveryEmail' => 'email:rfc'], [], ['recoveryEmail' => 'email']);
        }

        $workspace->setRecoveryEmail($email);

        return back()->with('recoverySaved', $email === '' ? 'Recovery email removed.' : 'Recovery email saved.');
    }

    public function reorder(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $ids = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids'];

        // Only update courses that belong to this workspace
        $allowed = Course::whereIn('id', $ids)->pluck('workspace_id', 'id');

        foreach ($ids as $position => $id) {
            if (($allowed[$id] ?? null) === $workspace->id) {
                Course::where('id', $id)->update(['position' => $position]);
            }
        }

        // An Inertia page, not 204: the app reads any other reply as a failure
        // and told the owner "That didn't go through" after the order saved.
        return redirect()->route('courses.index', ['workspace' => $workspace->slug]);
    }

    public function store(Request $request)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $data = $this->validatedCourse($request);

        $base = Str::limit(Str::slug($data['code']), 60, '') ?: 'course';
        $slug = $base;
        $n = 2;
        while (Course::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        $nextPosition = Course::max('position') + 1;

        $course = Course::create([
            'code' => $data['code'],
            'title' => $data['title'],
            'slug' => $slug,
            'position' => $nextPosition,
        ]);

        return redirect()->route('course.show', [
            'workspace' => $workspace->slug,
            'slug' => $course->slug,
        ])->with('created', "\u{201C}{$course->code}\u{201D} created.");
    }

    public function update(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        // WorkspaceScope constrains this to the current workspace.
        $course = Course::where('slug', $slug)->firstOrFail();

        $data = $this->validatedCourse($request, $course);

        // Slug is left untouched: classmates' shared /c/{slug} links stay valid.
        $course->update([
            'code' => $data['code'],
            'title' => $data['title'],
        ]);

        return redirect()
            ->route('courses.index', ['workspace' => $workspace->slug])
            ->with('created', "\u{201C}{$course->code}\u{201D} updated.");
    }

    /**
     * Into the board's folded "Past courses", or back out. Only the list
     * changes, for everyone: its files stay and its link still opens it.
     */
    public function setPast(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        // WorkspaceScope constrains this to the current workspace.
        $course = Course::where('slug', $slug)->firstOrFail();
        $past = (bool) $request->validate(['past' => 'required|boolean'])['past'];

        if ($past !== ($course->past_at !== null)) {
            $course->forceFill([
                'past_at' => $past ? now() : null,
                // The current courses may have been reordered since, so its old
                // place means nothing: it comes back at the end.
                'position' => $past ? $course->position : Course::max('position') + 1,
            ])->save();
        }

        return redirect()
            ->route('courses.index', ['workspace' => $workspace->slug])
            ->with('created', $past
                ? "“{$course->code}” moved to past courses."
                : "“{$course->code}” is back in your courses.");
    }

    /**
     * A course and every file in it, for a class that dropped it or a new
     * semester on the same board. With files on it the owner types its name
     * first, as for the whole board; an empty one, often a typo, just goes.
     */
    public function destroyCourse(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        // WorkspaceScope constrains this to the current workspace.
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($course->materials()->exists()) {
            $typed = Str::lower(trim((string) $request->input('confirmName', '')));
            if ($typed !== Str::lower(trim($course->code))) {
                return back()->withErrors(['confirmCourse' => "That doesn’t match. Type “{$course->code}” to delete the course."]);
            }
        }

        $code = $course->code;
        $course->purge();

        return redirect()
            ->route('courses.index', ['workspace' => $workspace->slug])
            ->with('created', "“{$code}” deleted.");
    }

    /**
     * A course needs a name; a code is optional, since a school's "Biology" has none.
     * Without one the name stands in as the code, so links, zips and share messages
     * that lead with the code keep working, and pages show the name once.
     *
     * @return array{code: string, title: string}
     */
    private function validatedCourse(Request $request, ?Course $editing = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'code' => ['nullable', 'string', 'max:40', 'regex:/\p{L}/u'],
        ], [
            'title.required' => 'Give the course a name.',
            'code.regex' => 'A course code should include letters, like “PHYS 101”.',
        ]);

        $title = trim(strip_tags($data['title']));
        $code = trim(strip_tags((string) ($data['code'] ?? '')));
        $field = $code === '' ? 'title' : 'code';
        $code = $code === '' ? $title : $code;

        // Unique within this board (WorkspaceScope), ignoring the course being edited.
        // Compared here because SQLite's lower() only knows A–Z: it would let "Физика" in twice.
        $taken = Course::query()
            ->when($editing, fn ($q) => $q->whereKeyNot($editing->id))
            ->pluck('code')
            ->contains(fn ($other) => mb_strtolower(trim($other)) === mb_strtolower($code));
        if ($taken) {
            throw ValidationException::withMessages([
                $field => "This board already has a course called “{$code}”. Pick a different one.",
            ]);
        }

        return ['code' => $code, 'title' => $title];
    }
}
