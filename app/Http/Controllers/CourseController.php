<?php

namespace App\Http\Controllers;

use App\Models\BlockedUpload;
use App\Models\Course;
use App\Models\Material;
use App\Services\TelegramNotifier;
use App\Support\BoardMarkdown;
use App\Support\ClientKey;
use App\Support\LastSeen;
use App\Support\Markdown;
use App\Support\MyUploads;
use App\Support\RecentWorkspaces;
use App\Support\ShortAge;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

class CourseController extends Controller
{
    public function show(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();

        if ($redirect = $this->redeemOwnerQuery($request, $workspace, route('course.show', ['workspace' => $workspace->slug, 'slug' => $slug]))) {
            return $redirect;
        }

        $course = Course::where('slug', $slug)->firstOrFail();

        view()->share('ogCourse', $course);

        $newSince = LastSeen::since($request, $course->id);
        Cookie::queue(LastSeen::mark($request, $course->id));
        if ($this->isOwner() && ($recent = RecentWorkspaces::touch($request, $workspace))) {
            Cookie::queue($recent);
        }

        $search = $this->searchInput($request);
        // Once the owner has arranged files, their order is what the class sees first.
        $arranged = $course->materials()->whereNotNull('position')->exists();
        $sort = $request->input('sort', $arranged ? 'board' : 'newest');
        if ($sort === 'board' && ! $arranged) {
            $sort = 'newest';
        }

        $query = $course->materials();
        if ($search) {
            foreach (array_slice(preg_split('/\s+/', $search), 0, 8) as $term) {
                $this->whereLikeAny($query, ['title', 'original_filename'], $term);
            }
        }
        $query->orderByRaw('pinned_at IS NULL')->orderByDesc('pinned_at');
        match ($sort) {
            'oldest' => $query->oldest(),
            'az' => $query->orderByRaw('COALESCE(title, original_filename) collate nocase asc'),
            // Files added since the owner last arranged have no place yet:
            // they lead, newest first, so the class sees what's new.
            'board' => $query->orderByRaw('position IS NOT NULL')->orderBy('position')->latest(),
            default => $query->latest(),
        };

        if (Markdown::wanted($request)) {
            return Markdown::response(BoardMarkdown::course($workspace, $course, $query->get()));
        }

        $sectionCounts = $course->materials()
            ->selectRaw('section, count(*) as total')
            ->groupBy('section')
            ->pluck('total', 'section');
        $pinnedCounts = $course->materials()->whereNotNull('pinned_at')
            ->selectRaw('section, count(*) as total')
            ->groupBy('section')
            ->pluck('total', 'section');

        $isOwner = $this->isOwner();
        // A course can hold 2,000 files, so whatever is the same for every row is
        // worked out once: route() and Carbon per row took most of the page's time.
        $now = now()->toDateTimeImmutable();
        $fileUrl = route('material.download', ['token' => ':token']);
        $ownerDeleteUrl = route('material.destroy', ['material' => ':id', 'token' => 'owner']);
        $myDeleteUrl = route('material.destroy-mine', ['workspace' => $workspace->slug, 'slug' => $course->slug, 'material' => ':id']);
        $mine = array_flip(MyUploads::read($request));

        $materials = $query->get()->map(function ($m) use ($now, $newSince, $isOwner, $mine, $fileUrl, $ownerDeleteUrl, $myDeleteUrl) {
            $createdAt = $m->created_at->toDateTimeImmutable();
            $url = filled($m->download_token) ? str_replace(':token', $m->download_token, $fileUrl) : null;

            return [
                'id' => $m->id,
                'section' => $m->section,
                'displayName' => $m->displayName(),
                'original_filename' => $m->original_filename,
                'fileTypeLabel' => $m->fileTypeLabel(),
                'file_size' => $m->file_size,
                // Names given before the field was dropped still show.
                'uploader_name' => $m->uploader_name,
                'pinned' => $m->pinned_at !== null,
                'created_at_human' => ShortAge::of($createdAt, $now),
                'is_new' => $createdAt->getTimestamp() > $newSince,
                'download_url' => $url,
                'preview_url' => $url !== null && $m->isPreviewable() ? $url.'?view=1' : null,
                // Owner mode deletes anything; otherwise only a file this browser uploaded.
                'delete_url' => match (true) {
                    $isOwner => str_replace(':id', (string) $m->id, $ownerDeleteUrl),
                    isset($mine[$m->manage_token ?? '']) => str_replace(':id', (string) $m->id, $myDeleteUrl),
                    default => null,
                },
                'title' => $m->title,
            ];
        });

        return Inertia::render('CoursePage', [
            'workspace' => ['name' => $workspace->name, 'slug' => $workspace->slug],
            'course' => ['id' => $course->id, 'code' => $course->code, 'title' => $course->title, 'slug' => $course->slug],
            'isOwner' => $isOwner,
            'storageFull' => $workspace->storageFull(),
            'canUpload' => ! $workspace->uploads_owner_only || $this->isOwner(),
            'storageUsed' => $storageUsed = $workspace->storageBytes(),
            'storageCap' => $storageCap = (int) config('noteshare.workspace_storage_bytes'),
            'storagePct' => $storageCap > 0 ? min(100, (int) round($storageUsed / $storageCap * 100)) : 0,
            'passphraseNeeded' => filled($workspace->upload_passphrase) && session($workspace->uploadUnlockKey()) !== true,
            'sections' => Material::SECTIONS,
            'sectionCounts' => $sectionCounts,
            'pinnedCounts' => $pinnedCounts,
            'maxPinned' => Material::MAX_PINNED_PER_SECTION,
            'materials' => $materials,
            'resultCount' => $course->materials()->count(),
            'search' => $search,
            'sort' => $sort,
            'arranged' => $arranged,
        ]);
    }

    /** The owner's order for one section's files, top to bottom. */
    public function reorder(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $course = Course::where('slug', $slug)->firstOrFail();
        $data = $request->validate([
            'section' => 'required|in:'.implode(',', array_keys(Material::SECTIONS)),
            'ids' => 'required|array',
            'ids.*' => 'integer|distinct',
        ]);

        DB::transaction(fn () => $this->arrange($course, $data['section'], $data['ids']));

        // The clean URL: no search, and the default sort is now the board order.
        return redirect()->route('course.show', ['workspace' => $workspace->slug, 'slug' => $course->slug])
            ->with('notice', 'New order saved');
    }

    private function arrange(Course $course, string $section, array $ids): void
    {
        // Only this section's files; an id from anywhere else is skipped.
        $here = array_flip($course->materials()->where('section', $section)->pluck('id')->all());
        $ids = array_values(array_filter($ids, fn ($id) => isset($here[$id])));

        foreach ($ids as $position => $id) {
            $course->materials()->whereKey($id)->update(['position' => $position]);
        }
    }

    public function downloadSection(Request $request, string $workspaceSlug, string $slug, string $section)
    {
        abort_unless(isset(Material::SECTIONS[$section]), 404);
        $this->limitZips($request);

        $course = Course::where('slug', $slug)->firstOrFail();

        $materials = $course->materials()
            ->where('section', $section)
            ->latest()
            ->get();

        return $this->zipResponse($course, $materials, Str::slug(Material::SECTIONS[$section]));
    }

    /** The files a visitor ticked, from any section. A plain link, like the section's zip. */
    public function downloadSelected(Request $request, string $workspaceSlug, string $slug)
    {
        $ids = $request->input('ids');
        $ids = collect(is_string($ids) ? explode('-', $ids) : [])
            ->filter(fn ($id) => ctype_digit($id) && strlen($id) < 19)
            ->unique();
        abort_if($ids->isEmpty(), 404);
        abort_if($ids->count() > Material::MAX_SELECTED_DOWNLOAD, 422, 'That’s too many files at once. Pick up to '.Material::MAX_SELECTED_DOWNLOAD.'.');
        $this->limitZips($request);

        $course = Course::where('slug', $slug)->firstOrFail();

        // Only this course's files; an id from anywhere else is skipped.
        $materials = $course->materials()->whereIn('id', $ids)->latest()->get();

        return $this->zipResponse($course, $materials, 'files');
    }

    /** One allowance for both kinds of zip, so picking files isn't a way round it. */
    private function limitZips(Request $request): void
    {
        $key = 'section_zip:'.ClientKey::of($request).':'.$this->workspace()->id;
        $anyKey = 'section_zip_any:'.ClientKey::of($request);
        if (RateLimiter::tooManyAttempts($key, 10) || RateLimiter::tooManyAttempts($anyKey, 20)) {
            abort(429, 'Too many downloads. Try again in a few minutes.');
        }
        RateLimiter::hit($key, 600);
        RateLimiter::hit($anyKey, 3600);
    }

    private function zipResponse(Course $course, $materials, string $label)
    {
        abort_if($materials->isEmpty(), 404);

        $free = disk_free_space(sys_get_temp_dir());
        $needed = (int) $materials->sum('file_size') + 256 * 1024 * 1024;
        if ($free === false || $free < $needed) {
            abort(503, 'Downloads are busy right now. Try again in a few minutes.');
        }

        // Two zips at a time site-wide: each one holds a worker and up to a
        // board's worth of temp disk, and the free-space check above only
        // looks, it doesn't reserve.
        $slot = null;
        foreach ([1, 2] as $n) {
            if (($lock = Cache::lock("section_zip_slot:{$n}", 600))->get()) {
                $slot = $lock;
                break;
            }
        }
        abort_if($slot === null, 503, 'Downloads are busy right now. Try again in a minute.');

        try {
            return $this->buildZip($course, $materials, $label);
        } finally {
            $slot->release();
        }
    }

    private function buildZip(Course $course, $materials, string $label)
    {
        $materials->each->setRelation('course', $course);

        $zipPath = tempnam(sys_get_temp_dir(), 'slipzip');
        try {
            $zip = new \ZipArchive;
            $zip->open($zipPath, \ZipArchive::OVERWRITE);

            // Names are compared lowercased: Windows and macOS unzip "a.pdf" and
            // "A.pdf" onto each other.
            $used = [];
            $added = 0;
            // Week 1 in Notes and Week 1 in Slides stay told apart.
            $folders = $materials->pluck('section')->unique()->count() > 1;
            foreach ($materials as $material) {
                $realPath = Storage::disk('local')->path($material->stored_path);
                if (! is_file($realPath)) {
                    continue;
                }

                $name = $material->downloadName();
                $ext = pathinfo($name, PATHINFO_EXTENSION);
                $base = pathinfo($name, PATHINFO_FILENAME);
                if ($folders) {
                    $base = Material::SECTIONS[$material->section].'/'.$base;
                    $name = Material::SECTIONS[$material->section].'/'.$name;
                }
                for ($n = 1; isset($used[mb_strtolower($name)]); $n++) {
                    $name = $ext !== '' ? "{$base} ({$n}).{$ext}" : "{$base} ({$n})";
                }
                $used[mb_strtolower($name)] = true;

                // PDFs and photos barely compress; storing them saves the CPU.
                $zip->addFile($realPath, $name);
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
                $added++;
            }
            $zip->close();
        } catch (Throwable $e) {
            @unlink($zipPath);

            throw $e;
        }

        if ($added === 0) {
            @unlink($zipPath);
            abort(404);
        }

        $filename = "{$course->slug}-{$label}.zip";

        return response()
            ->download($zipPath, $filename)
            ->deleteFileAfterSend(true);
    }

    public function bulkDelete(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $course = Course::where('slug', $slug)->firstOrFail();

        $ids = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'])['ids'];

        $materials = $course->materials()->whereIn('id', $ids)->get();

        $materials->each->discard();

        $count = $materials->count();

        return back()->with('notice', $count === 1 ? '1 file removed.' : "{$count} files removed.");
    }

    /** The owner moving the files they ticked to one section. */
    public function bulkMove(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        abort_unless($this->isOwner(), 403);

        $course = Course::where('slug', $slug)->firstOrFail();
        $data = $request->validate([
            'section' => 'required|in:'.implode(',', array_keys(Material::SECTIONS)),
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            // The section's order with the file in it, when it was dropped at a chosen spot.
            'order' => 'array',
            'order.*' => 'integer|distinct',
        ]);
        $to = Material::SECTIONS[$data['section']];

        [$count, $unpinned] = DB::transaction(function () use ($course, $data) {
            $materials = $course->materials()
                ->whereIn('id', $data['ids'])
                ->where('section', '!=', $data['section'])
                ->orderByDesc('pinned_at')
                ->get();
            $room = Material::MAX_PINNED_PER_SECTION
                - $course->materials()->where('section', $data['section'])->whereNotNull('pinned_at')->count();
            $unpinned = 0;

            foreach ($materials as $material) {
                $material->section = $data['section'];
                // As when one file is moved: it leads its new section, like a new file.
                $material->position = null;
                if ($material->pinned_at !== null && $room-- <= 0) {
                    $material->pinned_at = null;
                    $unpinned++;
                }
                $material->save();
            }
            if ($materials->isNotEmpty()) {
                $this->arrange($course, $data['section'], $data['order'] ?? []);
            }

            return [$materials->count(), $unpinned];
        });

        $moved = $count === 1 ? '1 file' : "{$count} files";

        // As after a reorder: the clean URL shows the order the file was dropped into.
        $next = empty($data['order']) ? back()
            : redirect()->route('course.show', ['workspace' => $workspace->slug, 'slug' => $course->slug]);

        return $next->with('notice', match (true) {
            $count === 0 => "Already in {$to}",
            $unpinned > 0 => "{$moved} moved to {$to}, {$unpinned} unpinned. {$to} can have ".Material::MAX_PINNED_PER_SECTION.' pinned.',
            default => "{$moved} moved to {$to}",
        });
    }

    /** The uploader's Undo for a batch: only files whose manage_token they were handed. */
    public function undoUpload(Request $request, string $workspaceSlug, string $slug)
    {
        $this->workspace();
        $course = Course::where('slug', $slug)->firstOrFail();

        $tokens = array_values(array_filter(
            (array) $request->input('tokens', []),
            fn ($t) => is_string($t) && strlen($t) === 40,
        ));
        $materials = $tokens === []
            ? collect()
            : $course->materials()->whereIn('manage_token', array_slice($tokens, 0, 20))->get();

        abort_if($materials->isEmpty(), 403);

        $materials->each->discard();

        $count = $materials->count();

        return back()
            ->with('notice', $count === 1 ? 'File removed.' : "{$count} files removed.")
            ->withCookie(MyUploads::remove($request, $materials->pluck('manage_token')->all()));
    }

    /** The uploader deleting their own file later, from the browser that uploaded it. */
    public function destroyMine(Request $request, string $workspaceSlug, string $slug, int $material)
    {
        $this->workspace();
        // WorkspaceScope keeps both lookups on this board.
        $course = Course::where('slug', $slug)->firstOrFail();
        $material = $course->materials()->whereKey($material)->firstOrFail();

        abort_unless(MyUploads::holds($request, $material->manage_token), 403);

        $token = $material->manage_token;
        $material->discard();

        return back()
            ->with('notice', 'File removed.')
            ->withCookie(MyUploads::remove($request, [$token]));
    }

    public function pin(Request $request, string $workspaceSlug, string $slug, int $material)
    {
        $this->workspace();
        abort_unless($this->isOwner(), 403);

        $course = Course::where('slug', $slug)->firstOrFail();
        $material = $course->materials()->whereKey($material)->firstOrFail();

        $pin = $request->boolean('pinned');

        if ($pin && $material->pinned_at === null) {
            $pinnedHere = $course->materials()->where('section', $material->section)->whereNotNull('pinned_at')->count();
            if ($pinnedHere >= Material::MAX_PINNED_PER_SECTION) {
                return back()->withErrors(['pin' => 'Up to '.Material::MAX_PINNED_PER_SECTION.' pinned files per section. Unpin one first.']);
            }
        }

        $material->forceFill(['pinned_at' => $pin ? ($material->pinned_at ?? now()) : null])->save();

        return back()->with('notice', $pin ? 'Pinned to the top of '.Material::SECTIONS[$material->section] : 'Unpinned');
    }

    public function update(Request $request, string $workspaceSlug, string $slug, int $material)
    {
        $this->workspace();
        abort_unless($this->isOwner(), 403);

        $course = Course::where('slug', $slug)->firstOrFail();
        $material = $course->materials()->whereKey($material)->firstOrFail();

        $data = $request->validate([
            'name' => 'nullable|string|max:120',
            'section' => 'required|in:'.implode(',', array_keys(Material::SECTIONS)),
        ], [
            'name.max' => 'That name is too long. Keep it under 120 characters.',
        ]);

        $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($data['name'] ?? ''))));
        $material->title = $name === '' || $name === pathinfo($material->original_filename, PATHINFO_FILENAME) ? null : $name;

        $moved = $data['section'] !== $material->section;
        $unpinned = $moved && $material->pinned_at !== null
            && $course->materials()->where('section', $data['section'])->whereNotNull('pinned_at')->count() >= Material::MAX_PINNED_PER_SECTION;
        $material->section = $data['section'];
        if ($moved) {
            // Its place was in the old section; in the new one it leads, like a new file.
            $material->position = null;
        }
        if ($unpinned) {
            $material->pinned_at = null;
        }
        $material->save();

        $to = Material::SECTIONS[$material->section];

        return back()->with('notice', match (true) {
            $unpinned => "Moved to {$to} and unpinned. {$to} already has ".Material::MAX_PINNED_PER_SECTION.' pinned.',
            $moved => "Moved to {$to}",
            default => 'Saved',
        });
    }

    public function exitOwner(Request $request)
    {
        $workspace = $this->workspace();
        session()->forget($workspace->ownerSessionKey());

        return back();
    }

    public function report(Request $request, string $workspaceSlug, string $slug, int $material)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        $material = $course->materials()->whereKey($material)->firstOrFail();

        $key = 'report:'.$material->id.':'.ClientKey::of($request);
        $clientKey = 'report_any:'.ClientKey::of($request);
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($clientKey, 20)) {
            return back()->with('reported', 'Thanks — this file has already been reported.');
        }
        RateLimiter::hit($key, 600);
        RateLimiter::hit($clientKey, 3600);

        $reason = trim((string) $request->input('reason', ''));
        $reason = $reason !== '' ? strip_tags(mb_substr($reason, 0, 280)) : null;

        // Persist for the operator dashboard, then notify (best-effort).
        $material->reports()->create([
            'reason' => $reason,
            'reporter_ip' => $request->ip(),
        ]);

        dispatch(fn () => app(TelegramNotifier::class)->notifyReport($material, $reason))->afterResponse();

        return back()->with('reported', 'Thanks — reported to the site operator for review.');
    }

    public function upload(Request $request, string $workspaceSlug, string $slug)
    {
        $workspace = $this->workspace();
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($workspace->uploads_owner_only && ! $this->isOwner()) {
            return back()->withErrors(['files' => 'Only the board\'s owner can add files here.']);
        }

        $data = $request->validate([
            'section' => 'required|in:'.implode(',', array_keys(Material::SECTIONS)),
            'title' => 'nullable|string|max:120',
            'passphrase' => 'nullable|string',
            'files' => 'required|array|min:1|max:20',
            'files.*' => ['file', 'max:25600', 'mimes:pdf,docx,pptx,png,jpg,jpeg', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,image/png,image/jpeg',
                function (string $attribute, mixed $file, \Closure $fail) {
                    $norm = fn (?string $e) => $e === 'jpeg' ? 'jpg' : strtolower((string) $e);
                    $named = $norm($file->getClientOriginalExtension());
                    if (! in_array($named, ['pdf', 'docx', 'pptx', 'png', 'jpg'], true) || $named !== $norm($file->guessExtension())) {
                        $fail('A file\'s name doesn\'t match what\'s inside it. Upload the original PDF, Word, PowerPoint or image file.');
                    }
                },
            ],
        ], [
            'files.required' => 'Choose at least one file to upload.',
            'files.min' => 'Choose at least one file to upload.',
            'files.max' => 'You can upload up to 20 files at once.',
            'files.*.mimes' => 'Unsupported file type. Use PDF, Word, PowerPoint, or an image (PNG/JPG).',
            'files.*.mimetypes' => 'Unsupported file type. Use PDF, Word, PowerPoint, or an image (PNG/JPG).',
            'files.*.max' => 'That file is too large — each file can be up to 25 MB.',
            'title.max' => 'That title is too long — keep it under 120 characters.',
        ]);

        // Per board, with a looser all-boards cap: a class on campus Wi-Fi or
        // one carrier address shares an IP, and a homework drop is one batch each.
        $rlKey = 'upload:'.$workspace->id.':'.ClientKey::of($request);
        $rlAny = 'upload_any:'.ClientKey::of($request);
        if (RateLimiter::tooManyAttempts($rlKey, 60) || RateLimiter::tooManyAttempts($rlAny, 120)) {
            return back()->withErrors(['files' => 'Too many uploads in a short time. Please wait a few minutes and try again.']);
        }
        RateLimiter::hit($rlKey, 600);
        RateLimiter::hit($rlAny, 600);

        $free = disk_free_space(storage_path('app/private'));
        if ($free === false || $free < (int) config('noteshare.min_free_disk_bytes')) {
            return back()->withErrors(['files' => 'The site is at capacity — please try again later.']);
        }

        // Legacy boards only; nothing sets a passphrase any more. The owner is
        // let through, and the budget is per client so nobody can lock the class out.
        if (filled($workspace->upload_passphrase) && session($workspace->uploadUnlockKey()) !== true && ! $this->isOwner()) {
            $key = 'upload_passphrase:'.$workspace->id.':'.ClientKey::of($request);
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return back()->withErrors(['passphrase' => 'Too many attempts. Try again in a few minutes.']);
            }

            if (! $workspace->uploadPassphraseMatches($data['passphrase'] ?? null)) {
                RateLimiter::hit($key, 600);

                return back()->withErrors(['passphrase' => "That passphrase isn't right — ask your course rep."]);
            }

            RateLimiter::clear($key);
            session([$workspace->uploadUnlockKey() => true]);
        }

        $files = $request->file('files');

        $title = count($files) === 1 && isset($data['title']) ? strip_tags($data['title']) : null;

        // One batch per board at a time: the caps and the duplicate check read
        // the board's totals, and two batches at once would both pass them.
        $lock = Cache::lock('upload:board:'.$workspace->id, 120);
        try {
            $lock->block(20);
        } catch (LockTimeoutException) {
            return back()->withErrors(['files' => 'Someone else is uploading to this board right now. Try again in a minute.']);
        }

        $byOwner = $this->isOwner();
        try {
            $remaining = $workspace->storageRemaining();
            $filesLeft = $workspace->filesRemaining();
            $created = [];
            $skipped = 0;
            $blocked = 0;
            $duplicate = 0;
            $duplicateName = null;
            $failed = 0;
            $seenHashes = $course->materials()->whereNotNull('content_hash')->pluck('content_hash')->flip();

            foreach ($files as $file) {
                $hash = hash_file('sha256', $file->getRealPath());

                // Refuse files the operator previously removed (exact-content match).
                if (BlockedUpload::where('content_hash', $hash)->exists()) {
                    $blocked++;

                    continue;
                }

                if ($seenHashes->has($hash)) {
                    $duplicate++;
                    $duplicateName ??= $course->materials()->where('content_hash', $hash)->value('title')
                        ?? $course->materials()->where('content_hash', $hash)->value('original_filename');

                    continue;
                }

                $size = (int) $file->getSize();
                if ($size > $remaining || $filesLeft <= 0) {
                    $skipped++;

                    continue;
                }
                // throw => false on the local disk: a failed write is a false path, not an exception.
                $path = $file->store('materials', 'local');
                if ($path === false) {
                    report(new RuntimeException("An upload to course {$course->id} could not be written to disk."));
                    $failed++;

                    continue;
                }

                try {
                    $material = $course->materials()->create([
                        'section' => $data['section'],
                        'title' => $title,
                        'original_filename' => $this->sanitizeFilename($file->getClientOriginalName()),
                        'stored_path' => $path,
                        'by_owner' => $byOwner,
                        'manage_token' => Str::random(40),
                        'download_token' => Str::random(40),
                        'file_size' => $size,
                        'content_hash' => $hash,
                    ]);
                } catch (Throwable $e) {
                    Storage::disk('local')->delete($path);

                    throw $e;
                }
                $remaining -= $size;
                $filesLeft--;
                $seenHashes->put($hash, true);

                $created[] = $material;
            }
        } finally {
            $lock->release();
        }

        if (count($created) === 0) {
            if ($blocked > 0 && $skipped === 0 && $duplicate === 0 && $failed === 0) {
                return back()->withErrors(['files' => 'That file was removed by the site operator and can’t be re-uploaded.']);
            }

            if ($duplicate > 0 && $skipped === 0 && $blocked === 0 && $failed === 0) {
                $where = $duplicateName ? " as \"{$duplicateName}\"" : '';

                return back()->withErrors(['files' => $duplicate === 1
                    ? "That file is already on this board{$where}."
                    : 'Those files are already on this board.']);
            }

            if ($failed > 0) {
                return back()->withErrors(['files' => 'Those files couldn’t be saved. Please try again.']);
            }

            return back()->withErrors(['files' => 'This board is full — ask the owner to delete old files.']);
        }

        $count = count($created);
        // One Telegram message for the batch, from plain values: a message per
        // file trips Telegram's limits, and a model re-fetched after Undo throws.
        $summary = TelegramNotifier::uploadSummary($created);
        dispatch(fn () => app(TelegramNotifier::class)->notifyUploads($summary))->afterResponse();

        $message = $count === 1 ? 'File added.' : "{$count} files added.";
        if ($duplicate > 0) {
            $message .= $duplicate === 1
                ? ' 1 skipped — already on the board.'
                : " {$duplicate} skipped — already on the board.";
        }
        if ($skipped > 0) {
            $message .= " {$skipped} skipped — board is full.";
        }
        if ($blocked > 0) {
            $message .= " {$blocked} blocked — removed by the operator.";
        }
        if ($failed > 0) {
            $message .= " {$failed} couldn’t be saved — try those again.";
        }

        $response = back()->with([
            'uploaded' => $message,
            'manageUrl' => $count === 1 ? $created[0]->manageUrl() : null,
            // Several files: one Undo for the lot, by each file's own manage_token.
            'undoBatch' => $count > 1 ? [
                'url' => route('course.undo-upload', ['workspace' => $workspace->slug, 'slug' => $course->slug]),
                'tokens' => array_map(fn (Material $m) => $m->manage_token, $created),
            ] : null,
            // For "Tell the class": the message names what's new.
            'addedName' => $count === 1 ? $created[0]->displayName() : null,
            'addedCount' => $count,
        ]);

        return $byOwner
            ? $response
            : $response->withCookie(MyUploads::add($request, array_map(fn (Material $m) => $m->manage_token, $created)));
    }

    private function sanitizeFilename(string $name): string
    {
        // Drop any path components a client may have sent (basename only).
        $name = basename(str_replace('\\', '/', $name));
        // Remove control chars incl. CR/LF (header injection), quotes and angle brackets.
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\<>]+/', '', $name);
        $name = trim(preg_replace('/\s+/', ' ', $name));

        return $name !== '' ? mb_substr($name, 0, 200) : 'file';
    }
}
