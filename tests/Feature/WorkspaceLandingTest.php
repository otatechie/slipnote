<?php

namespace Tests\Feature;

use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceLandingTest extends TestCase
{
    use RefreshDatabase;

    /** A board's link: its name, then a 6-character random code. */
    private const LINK = '/^cs-masters-2026-[a-hj-km-np-z2-9]{6}$/';

    public function test_creating_a_workspace_shows_the_one_time_owner_link_with_save_safeguards(): void
    {
        $response = $this->post('/workspaces', ['name' => 'CS Masters 2026']);

        $ws = Workspace::firstWhere('name', 'CS Masters 2026');
        $this->assertNotNull($ws);
        $this->assertMatchesRegularExpression(self::LINK, $ws->slug);

        // Flash data carries the receipt
        $response->assertSessionHas('createdName', 'CS Masters 2026');
        $response->assertSessionHas('createdUrl', fn ($v) => str_ends_with($v, '/'.$ws->slug));
        $response->assertSessionHas('ownerUrl');
    }

    public function test_a_class_name_typed_on_the_home_page_is_carried_to_start(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('action="'.route('start').'"', false)
            ->assertSee('name="name"', false)
            ->assertSee(route('start', ['open' => 1]), false);

        $name = fn (string $query) => $this->get('/start'.$query)->assertOk()->viewData('page')['props']['name'];

        $this->assertSame('ECON Level 200', $name('?name=+ECON+Level+200+'));
        $this->assertSame('', $name(''));
        $this->assertSame('', $name('?name='));
        $this->assertSame('', $name('?name[]=x'));
        $this->assertSame(60, mb_strlen($name('?name='.str_repeat('a', 200))));
        $this->assertSame(0, Workspace::count()); // opening the link makes nothing
    }

    public function test_proceed_is_a_no_op_when_nothing_was_created(): void
    {
        // The home page renders without flash data
        $this->get('/')->assertOk();
    }

    public function test_a_board_link_cannot_be_worked_out_from_its_name(): void
    {
        // The name alone used to be the link, so anyone could reach a board
        // by guessing "econ-level-200". Now two boards with one name (any
        // spelling) are both allowed, and neither sits at the bare name.
        foreach (['CS Masters 2026', 'cs masters 2026', '  CS   Masters   2026  '] as $name) {
            $this->post('/workspaces', ['name' => $name])->assertSessionHasNoErrors();
        }

        $slugs = Workspace::pluck('slug');
        $this->assertCount(3, $slugs->unique());
        $slugs->each(fn ($s) => $this->assertMatchesRegularExpression(self::LINK, $s));
        $this->get('/cs-masters-2026')->assertNotFound();
    }

    public function test_a_name_that_slugifies_to_empty_is_rejected(): void
    {
        $this->post('/workspaces', ['name' => '!!!'])
            ->assertSessionHasErrors(['name']);

        $this->assertSame(0, Workspace::count());
    }

    public function test_non_latin_board_names_are_accepted(): void
    {
        foreach (['ملاحظات الاقتصاد', 'Экономика 200', '日本語クラス'] as $name) {
            $this->post('/workspaces', ['name' => $name])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Workspace::count());
        Workspace::pluck('slug')->each(fn ($s) => $this->assertMatchesRegularExpression('/^[a-z0-9-]+-[a-hj-km-np-z2-9]{6}$/', $s));
    }

    public function test_open_takes_the_boards_link_in_any_form(): void
    {
        [$ws] = Workspace::provision('CS Masters 2026');
        $target = route('courses.index', ['workspace' => $ws->slug]);

        foreach ([
            'https://slipnote.co/'.$ws->slug,
            'slipnote.co/'.$ws->slug.'/c/some-course',
            $ws->slug,
            '  '.strtoupper($ws->slug).'  ',
        ] as $pasted) {
            $this->post('/workspaces/open', ['openLink' => $pasted])->assertRedirect($target);
        }
    }

    public function test_open_does_not_find_a_board_by_its_name(): void
    {
        Workspace::provision('CS Masters 2026');

        $this->post('/workspaces/open', ['openLink' => 'CS Masters 2026'])
            ->assertSessionHasErrors(['openLink']);
    }

    public function test_open_with_blank_or_unknown_input_says_so(): void
    {
        $this->post('/workspaces/open', ['openLink' => '   '])->assertSessionHasErrors(['openLink']);
        $this->post('/workspaces/open', ['openLink' => ['x']])->assertSessionHasErrors(['openLink']);
        $this->post('/workspaces/open', ['openLink' => 'nope-abcdef'])->assertSessionHasErrors(['openLink']);
    }

    public function test_trying_many_addresses_is_cut_off(): void
    {
        // Each miss is counted per client: walking through addresses to find
        // boards stops after 60 in ten minutes.
        for ($i = 0; $i < 60; $i++) {
            $this->get('/no-such-board-'.$i)->assertNotFound();
        }
        $this->get('/no-such-board-x')->assertStatus(429);
    }

    public function test_start_lists_managed_boards_with_their_counts_and_drops_deleted_ones(): void
    {
        [$ws] = Workspace::provision('Nursing Level 200');
        $course = $ws->courses()->create(['code' => 'NUR 201', 'title' => 'T', 'slug' => 'nur-201', 'workspace_id' => $ws->id]);
        $course->materials()->create(['section' => 'notes', 'original_filename' => 'a.pdf',
            'stored_path' => 'x/a.pdf', 'download_token' => 'dl-a', 'file_size' => 1]);

        $cookie = json_encode([
            ['slug' => $ws->slug, 'name' => 'Old name'],
            ['slug' => 'deleted-board', 'name' => 'Gone'],
        ]);

        $this->withCookie('recent_workspaces', $cookie)
            ->get('/start')
            ->assertInertia(fn ($page) => $page
                ->has('recent', 1)
                ->where('recent.0.slug', $ws->slug)
                ->where('recent.0.name', 'Nursing Level 200')
                ->where('recent.0.courses', 1)
                ->where('recent.0.files', 1));
    }

    public function test_start_mentions_school_spaces_only_to_someone_running_several_boards(): void
    {
        $boards = collect(['Grade 5 B', 'Grade 5 D', 'Grade 5 F'])->map(fn ($n) => Workspace::provision($n)[0]);
        $cookie = fn ($list) => json_encode($list->map(fn ($ws) => ['slug' => $ws->slug])->values()->all());

        $this->withCookie('recent_workspaces', $cookie($boards->take(2)))->get('/start')
            ->assertInertia(fn ($page) => $page->where('severalBoards', false));
        $this->flushHeaders();

        $this->withCookie('recent_workspaces', $cookie($boards))->get('/start')
            ->assertInertia(fn ($page) => $page->where('severalBoards', true));
        $this->flushHeaders();

        // Archived or deleted boards don't count towards it.
        $boards[2]->forceFill(['archived_at' => now()])->save();
        $this->withCookie('recent_workspaces', $cookie($boards))->get('/start')
            ->assertInertia(fn ($page) => $page->where('severalBoards', false));
    }

    public function test_opening_a_board_as_owner_moves_it_to_the_top_of_start(): void
    {
        [$a] = Workspace::provision('Board A');
        [$b] = Workspace::provision('Board B');
        $cookie = json_encode([
            ['slug' => $a->slug, 'name' => 'Board A'],
            ['slug' => $b->slug, 'name' => 'Board B'],
        ]);

        // Owner of B opens B: B moves first.
        $this->withCookie('recent_workspaces', $cookie)
            ->withSession([$b->ownerSessionKey() => $b->ownerSessionValue()])
            ->get('/'.$b->slug)
            ->assertOk()
            ->assertCookie('recent_workspaces', json_encode([
                ['slug' => $b->slug],
                ['slug' => $a->slug],
            ]));
    }

    public function test_start_keeps_twenty_boards_within_one_cookie(): void
    {
        // A teacher with a board per class, every one named at the 60-character limit.
        $boards = collect(range(1, 21))->map(fn ($i) => Workspace::provision(str_pad("Class {$i} ", 60, 'x'))[0]);
        $cookie = json_encode($boards->take(19)->map(fn ($ws) => ['slug' => $ws->slug])->all());

        $twentieth = $boards[19];
        $response = $this->withCookie('recent_workspaces', $cookie)
            ->withSession([$twentieth->ownerSessionKey() => $twentieth->ownerSessionValue()])
            ->get('/'.$twentieth->slug)
            ->assertOk();

        $set = collect($response->baseResponse->headers->getCookies())->first(fn ($c) => $c->getName() === 'recent_workspaces');
        $this->assertNotNull($set);
        // Encrypted on the wire; browsers drop a cookie past 4096 bytes.
        $this->assertLessThan(3800, strlen((string) $set));
        $response->assertCookie('recent_workspaces', json_encode(
            collect([$twentieth])->concat($boards->take(19))->map(fn ($ws) => ['slug' => $ws->slug])->values()->all()
        ));

        // The 21st pushes the oldest off the end.
        $cookie = json_encode($boards->take(20)->reverse()->values()->map(fn ($ws) => ['slug' => $ws->slug])->all());
        $last = $boards[20];
        $this->withCookie('recent_workspaces', $cookie)
            ->withSession([$last->ownerSessionKey() => $last->ownerSessionValue()])
            ->get('/'.$last->slug)
            ->assertCookie('recent_workspaces', json_encode(
                collect([$last])->concat($boards->take(20)->reverse()->take(19))->map(fn ($ws) => ['slug' => $ws->slug])->values()->all()
            ));
    }

    public function test_a_visitor_opening_a_board_does_not_reorder_start(): void
    {
        [$a] = Workspace::provision('Board A');
        [$b] = Workspace::provision('Board B');
        $cookie = json_encode([['slug' => $a->slug, 'name' => 'Board A']]);

        $this->withCookie('recent_workspaces', $cookie)
            ->get('/'.$b->slug)
            ->assertOk()
            ->assertCookieMissing('recent_workspaces');
    }

    public function test_a_board_never_takes_the_address_of_a_site_page(): void
    {
        // These pages are routed before the board catch-all; a board at their
        // address would be unreachable. The code keeps it off them.
        foreach (['Privacy', 'Terms', 'Start', 'Lecturers', 'Operator'] as $name) {
            [$ws] = Workspace::provision($name);
            $this->assertStringStartsWith(strtolower($name).'-', $ws->slug);
            $this->get('/'.$ws->slug)->assertOk();
        }

        $this->get('/lecturers')->assertOk()->assertSee('For lecturers');
    }

    public function test_the_landing_page_states_the_board_size_it_really_has(): void
    {
        config(['noteshare.workspace_storage_bytes' => 1_073_741_824]);
        $this->get('/')->assertOk()
            ->assertSee('A board holds up to 1 GB in all.')
            ->assertDontSee('1024 MB')
            ->assertDontSee('more than a semester needs');

        config(['noteshare.workspace_storage_bytes' => 500 * 1_048_576]);
        $this->get('/')->assertOk()->assertSee('A board holds up to 500 MB in all.');
    }

    public function test_the_landing_page_speaks_to_school_teachers_too(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('I teach several classes. How do I set that up?')
            ->assertSee('How long do files stay up?')
            ->assertSee('Make one board per class.')
            // The steps name a school subject beside a university course, not only ECON.
            ->assertSee('ECON 201 or Biology');
    }

    public function test_how_it_works_says_which_link_to_share(): void
    {
        // The owner link controls the board; posted in a class group, everyone could delete.
        $this->get('/')->assertOk()
            ->assertSee('You get two links')
            ->assertSee('a private owner link to keep safe');
    }

    public function test_the_legal_pages_describe_what_the_operator_can_really_do(): void
    {
        // Removal can leave a file re-uploadable, and other boards' copies stay up.
        $this->get('/lecturers')->assertOk()
            ->assertDontSee('can\'t be uploaded again anywhere', false)
            ->assertSee('Copies already on other boards need their own report');

        // Archiving exists, and the old owner link lasts until the new one is confirmed.
        $this->get('/terms')->assertOk()
            ->assertSee('remove or archive any board')
            ->assertSee('once you confirm the new one from the email')
            ->assertDontSee('once the replacement has been sent');
        $this->get('/privacy')->assertOk()->assertSee('The operator can also archive a board');
    }

    public function test_schools_find_their_page_from_the_homepage(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="'.route('schools').'"', false)
            ->assertSee('Want one space for your whole school? Talk to us.');
    }

    public function test_free_is_promised_per_class_not_as_no_paid_plan_ever(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('A free board for your class')
            ->assertDontSee('There is no paid plan');
    }

    public function test_the_landing_page_only_offers_help_it_can_give(): void
    {
        // Students don't have GitHub accounts: with no contact set, say nothing.
        config(['noteshare.feedback_whatsapp' => '', 'noteshare.feedback_email' => null]);
        $this->get('/')->assertOk()
            ->assertDontSee('Ask on GitHub')
            ->assertDontSee('Didn’t find your answer?', false);

        config(['noteshare.feedback_whatsapp' => '233200000000']);
        $this->get('/')->assertOk()
            ->assertSee('Didn’t find your answer?', false)
            ->assertSee('https://wa.me/233200000000', false);
    }

    public function test_the_landing_page_tells_teachers_uploads_can_be_locked(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Can I stop others adding files?')
            ->assertSee('lock uploads so only they add files');
    }

    public function test_someone_who_lost_their_owner_link_goes_on_to_recovery(): void
    {
        [$board] = Workspace::provision('CS Masters 2026');

        $this->post('/workspaces/open', ['openLink' => 'slipnote.co/'.$board->slug, 'recover' => true])
            ->assertRedirect(route('workspace.recover', ['workspace' => $board->slug]));
        $this->post('/workspaces/open', ['openLink' => 'slipnote.co/'.$board->slug, 'recover' => false])
            ->assertRedirect(route('courses.index', ['workspace' => $board->slug]));
        // A wrong link is caught here, as it is for opening a board.
        $this->post('/workspaces/open', ['openLink' => 'nope-abcdef', 'recover' => true])
            ->assertSessionHasErrors(['openLink']);
    }

    public function test_a_missing_class_name_is_asked_for_in_plain_words(): void
    {
        $this->post('/workspaces', ['name' => ''])
            ->assertSessionHasErrors(['name' => 'Please type your class’s name first.']);
        $this->post('/workspaces', ['name' => 'x'])
            ->assertSessionHasErrors(['name' => 'Use at least 2 characters.']);
    }
}
