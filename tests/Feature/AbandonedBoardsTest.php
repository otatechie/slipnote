<?php

namespace Tests\Feature;

use App\Mail\AbandonedBoardWarning;
use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use App\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Boards with no files that nobody opens for 30 days (90 with courses) are
 * removed; owners with a recovery email are warned a week before; opening the board resets both.
 */
class AbandonedBoardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        config(['mail.default' => 'smtp']);
    }

    private function board(string $name, int $idleDays, bool $withFile = false, ?string $email = null): Workspace
    {
        [$ws] = Workspace::provision($name);
        $ws->forceFill(['created_at' => now()->subDays($idleDays + 1), 'last_accessed_at' => now()->subDays($idleDays)])->saveQuietly();
        if ($email) {
            $ws->setRecoveryEmail($email);
        }
        if ($withFile) {
            app(Tenancy::class)->set($ws);
            $course = Course::create(['code' => 'X 1', 'title' => 'X', 'slug' => 'x-1']);
            Storage::disk('local')->put('materials/keep.pdf', 'x');
            $course->materials()->create(['section' => 'notes', 'original_filename' => 'keep.pdf',
                'stored_path' => 'materials/keep.pdf', 'download_token' => 'dl-'.$name, 'file_size' => 1]);
        }

        return $ws->fresh();
    }

    public function test_an_empty_board_unopened_for_30_days_is_removed(): void
    {
        $dead = $this->board('Dead', 31);
        $recent = $this->board('Recent', 10);
        $withFile = $this->board('Has A File', 200, withFile: true);

        [$removed] = Workspace::pruneAbandoned();

        $this->assertSame(1, $removed);
        $this->assertNull(Workspace::find($dead->id));
        $this->assertNotNull(Workspace::find($recent->id));
        $this->assertNotNull(Workspace::find($withFile->id));
        Storage::disk('local')->assertExists('materials/keep.pdf');
    }

    private function addCourse(Workspace $board): int
    {
        return $board->courses()->create(['code' => 'BIO 1', 'title' => 'Cells', 'slug' => 'bio-1', 'workspace_id' => $board->id])->id;
    }

    public function test_a_board_with_courses_set_up_is_kept_for_ninety_days(): void
    {
        $setUp = $this->board('Set Up', 80);
        $old = $this->board('Set Up Long Ago', 91);
        $this->addCourse($setUp);
        $this->addCourse($old);

        // Another board being open mustn't hide these courses from the count.
        app(Tenancy::class)->set($this->board('Open Now', 1));
        [$removed] = Workspace::pruneAbandoned();

        $this->assertSame(1, $removed);
        $this->assertNotNull(Workspace::find($setUp->id));
        $this->assertNull(Workspace::find($old->id));
    }

    public function test_an_owner_with_courses_set_up_is_warned_a_week_before_ninety_days(): void
    {
        $board = $this->board('Next Semester', 80, email: 'owner@example.com');
        $this->addCourse($board);

        Workspace::pruneAbandoned();
        Mail::assertNothingSent();

        $this->travel(4)->days();
        Workspace::pruneAbandoned();
        Mail::assertSent(AbandonedBoardWarning::class, 1);
    }

    public function test_a_file_added_while_the_clean_up_runs_saves_the_board(): void
    {
        $first = $this->board('First', 100);
        $second = $this->board('Second', 100);
        $courseId = $this->addCourse($second);

        // Both are listed as empty; the file lands while the first is being removed.
        Workspace::deleted(function (Workspace $gone) use ($first, $courseId) {
            if ($gone->is($first)) {
                Material::forceCreate(['course_id' => $courseId, 'section' => 'notes', 'original_filename' => 'late.pdf',
                    'stored_path' => 'materials/late.pdf', 'download_token' => 'dl-late', 'file_size' => 1]);
            }
        });
        [$removed] = Workspace::pruneAbandoned();

        $this->assertSame(1, $removed);
        $this->assertNotNull(Workspace::find($second->id));
        $this->assertSame(1, Material::count());
    }

    public function test_telegram_names_the_boards_removed(): void
    {
        config(['noteshare.telegram_bot_token' => 'bot', 'noteshare.telegram_chat_id' => '1']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->board('Class <b>4B</b>', 31);
        $this->board('Physics 200', 31);

        Workspace::pruneAbandoned();
        $this->app->terminate();

        Http::assertSent(fn ($request) => str_contains($request['text'], '2 boards removed')
            && str_contains($request['text'], '• Class <b>4B</b>')
            && str_contains($request['text'], '• Physics 200')
            && ! isset($request['parse_mode']));
    }

    public function test_only_the_owner_of_a_board_with_no_files_is_told_it_will_be_removed(): void
    {
        $empty = $this->board('Empty', 1);
        $setUp = $this->board('Set Up', 1);
        $this->addCourse($setUp);
        $kept = $this->board('Kept', 1, withFile: true);

        $days = function (Workspace $board, bool $owner) {
            $this->flushSession();
            $session = $owner ? [$board->ownerSessionKey() => $board->ownerSessionValue()] : [];

            return $this->withSession($session)->get('/'.$board->slug)->assertOk()->viewData('page')['props']['removedAfterDays'];
        };

        $this->assertSame(30, $days($empty, true));
        $this->assertSame(90, $days($setUp, true));
        $this->assertNull($days($kept, true));
        $this->assertNull($days($empty, false));
    }

    public function test_an_owner_with_a_recovery_email_is_warned_and_given_a_week(): void
    {
        $board = $this->board('Warn Me', 31, email: 'owner@example.com');

        // First pass: warned, not removed, even though 30 days have passed.
        [$removed, $warned] = Workspace::pruneAbandoned();
        $this->assertSame([0, 1], [$removed, $warned]);
        Mail::assertSent(AbandonedBoardWarning::class, fn ($m) => $m->hasTo('owner@example.com'));
        $this->assertNotNull($board->fresh()->abandon_warned_at);

        // Six days later: still there. A week later: removed.
        $this->travel(6)->days();
        Workspace::pruneAbandoned();
        $this->assertNotNull(Workspace::find($board->id));

        $this->travel(2)->days();
        Workspace::pruneAbandoned();
        $this->assertNull(Workspace::find($board->id));
        Mail::assertSent(AbandonedBoardWarning::class, 1);
    }

    public function test_opening_the_board_cancels_the_warning_and_resets_the_clock(): void
    {
        $board = $this->board('Saved', 31, email: 'owner@example.com');
        Workspace::pruneAbandoned();

        $this->withHeader('User-Agent', 'Mozilla/5.0')->get('/'.$board->slug)->assertOk();
        $this->assertNull($board->fresh()->abandon_warned_at);

        $this->travel(8)->days();
        Workspace::pruneAbandoned();
        $this->assertNotNull(Workspace::find($board->id));
    }

    public function test_a_link_preview_bot_does_not_count_as_opening_a_board(): void
    {
        $board = $this->board('Previewed', 31);

        $this->withHeader('User-Agent', 'WhatsApp/2.23.20.0')->get('/'.$board->slug)->assertOk();
        $this->assertTrue($board->fresh()->last_accessed_at->lt(now()->subDays(30)));

        Workspace::pruneAbandoned();
        $this->assertNull(Workspace::find($board->id));
    }

    public function test_the_operator_sees_when_an_empty_board_will_be_removed(): void
    {
        config(['noteshare.operator_secret' => 'op-secret']);
        $this->board('Fading', 20);

        $this->withSession(['operator_fp' => hash('sha256', 'op-secret')])
            ->get(route('operator.dashboard', ['tab' => 'boards', 'empty' => 1]))
            ->assertSee('removed in 10 days');
    }

    public function test_the_daily_run_happens_once_a_day(): void
    {
        // It runs after the response, so the app's terminate step fires it.
        $this->board('Gone Soon', 31);
        Workspace::pruneAbandonedDaily();
        $this->app->terminate();
        $this->assertSame(0, Workspace::count());

        // Already claimed today: nothing is queued for after this response.
        $this->board('Gone Tomorrow', 31);
        Bus::fake();
        Workspace::pruneAbandonedDaily();
        Bus::assertNothingDispatched();
        $this->assertSame(1, Workspace::count());

        $this->artisan('boards:prune-abandoned')->assertSuccessful();
        $this->assertSame(0, Workspace::count());
        $this->assertSame(0, Material::count());
    }

    public function test_a_failed_daily_run_lets_the_next_request_try_again(): void
    {
        $this->board('Gone Soon', 31);
        DB::statement('ALTER TABLE board_visit_days RENAME TO board_visit_days_away');

        Workspace::pruneAbandonedDaily();
        $this->app->terminate(); // fails on the missing table: reported, not thrown
        DB::statement('ALTER TABLE board_visit_days_away RENAME TO board_visit_days');

        // The claim is released, so the next request runs it again.
        $this->assertFalse(Cache::has('prune_abandoned_boards'));
    }

    public function test_operator_undo_copies_older_than_a_day_are_swept(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('operator-undo/old', 'x');
        $disk->put('operator-undo/new', 'x');
        touch($disk->path('operator-undo/old'), now()->subDays(2)->getTimestamp());

        Workspace::pruneOperatorUndoCopies();

        $disk->assertMissing('operator-undo/old');
        $disk->assertExists('operator-undo/new');
    }
}
