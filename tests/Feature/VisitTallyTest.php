<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\VisitTally;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\DB;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/**
 * Arrival counts and the feedback prompt: the two ways the operator learns
 * who uses SlipNote and why, without accounts and without tracking anyone.
 */
class VisitTallyTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/128 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Course::create(['code' => 'CS 101', 'title' => 'Intro', 'slug' => 'cs-101']);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    private function visit(string $url, array $headers = [], string $ip = '127.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeaders(['User-Agent' => self::BROWSER] + $headers)
            ->get($url);
    }

    private function tallies()
    {
        return DB::table('visit_tallies')->get();
    }

    // --- Counting ---

    public function test_an_arrival_on_a_board_is_counted_against_that_board_and_source(): void
    {
        $this->visit(route('courses.index', $this->wsParams()), ['Referer' => 'https://www.google.com.sa/'])->assertOk();

        $row = $this->tallies()->sole();
        $this->assertSame($this->workspace->id, (int) $row->workspace_id);
        $this->assertSame('google', $row->source);
        $this->assertSame(1, (int) $row->arrivals);
        $this->assertSame(now()->toDateString(), $row->day);
    }

    public function test_repeat_arrivals_add_to_one_row_not_many(): void
    {
        foreach (range(1, 3) as $_) {
            $this->visit(route('courses.index', $this->wsParams()));
        }

        $row = $this->tallies()->sole();
        $this->assertSame('direct', $row->source);
        $this->assertSame(3, (int) $row->arrivals);
    }

    public function test_moving_around_inside_the_site_is_not_an_arrival(): void
    {
        $this->visit(route('course.show', $this->wsParams(['slug' => 'cs-101'])), [
            'Referer' => route('courses.index', $this->wsParams()),
        ])->assertOk();

        $this->assertCount(0, $this->tallies());
    }

    public function test_link_preview_fetchers_and_crawlers_are_not_counted(): void
    {
        foreach (['WhatsApp/2.23.20.0 A', 'Googlebot/2.1', 'facebookexternalhit/1.1', ''] as $agent) {
            $this->withHeaders(['User-Agent' => $agent])->get(route('courses.index', $this->wsParams()));
        }

        $this->assertCount(0, $this->tallies());
    }

    public function test_the_landing_page_counts_as_not_on_a_board(): void
    {
        $this->visit(route('welcome'), ['Referer' => 'https://news.ycombinator.com/item?id=1'])->assertOk();

        $row = $this->tallies()->sole();
        $this->assertSame(0, (int) $row->workspace_id);
        $this->assertSame('news.ycombinator.com', $row->source);
    }

    public function test_an_ambassador_link_is_its_own_source(): void
    {
        $this->visit(route('welcome', ['ref' => 'knust-kwame']));

        $this->assertSame('ambassador', $this->tallies()->sole()->source);
    }

    public function test_nothing_personal_is_stored(): void
    {
        $this->visit(route('courses.index', $this->wsParams()), [], '203.0.113.9');

        $this->assertSame(
            ['id', 'day', 'workspace_id', 'country', 'source', 'arrivals'],
            array_keys((array) $this->tallies()->sole()),
        );
    }

    // --- Country ---

    public function test_country_is_read_from_cloudflare_only_through_a_trusted_proxy(): void
    {
        TrustProxies::at(['10.0.0.1']);

        $this->visit(route('courses.index', $this->wsParams()), ['CF-IPCountry' => 'SA'], '10.0.0.1');

        $this->assertSame('SA', $this->tallies()->sole()->country);
    }

    public function test_country_is_still_read_when_the_visitor_ip_comes_from_a_proxy_header(): void
    {
        // Production: Traefik is the peer, Cloudflare's header names the visitor.
        config(['noteshare.trusted_proxies' => ['10.0.0.1'], 'noteshare.client_ip_header' => 'CF-Connecting-IP']);
        TrustProxies::at(['10.0.0.1']);

        $this->visit(route('courses.index', $this->wsParams()), ['CF-IPCountry' => 'GH', 'CF-Connecting-IP' => '41.66.200.9'], '10.0.0.1');

        $this->assertSame('GH', $this->tallies()->sole()->country);
    }

    public function test_a_country_header_from_an_untrusted_client_is_ignored(): void
    {
        $this->visit(route('courses.index', $this->wsParams()), ['CF-IPCountry' => 'SA'], '198.51.100.7');

        $this->assertSame('', $this->tallies()->sole()->country);
    }

    public function test_unknown_and_tor_countries_are_stored_as_unknown(): void
    {
        TrustProxies::at(['10.0.0.1']);

        $this->visit(route('courses.index', $this->wsParams()), ['CF-IPCountry' => 'T1'], '10.0.0.1');

        $this->assertSame('', $this->tallies()->sole()->country);
    }

    // --- Operator view ---

    private function tally(int $daysAgo, string $source, int $arrivals, string $country = 'GH', ?int $board = null): void
    {
        DB::table('visit_tallies')->insert([
            'day' => now()->subDays($daysAgo)->toDateString(), 'workspace_id' => $board ?? $this->workspace->id,
            'country' => $country, 'source' => $source, 'arrivals' => $arrivals,
        ]);
    }

    private function visitorsTab(array $query = [])
    {
        config(['noteshare.operator_secret' => 'op-secret']);

        return $this->withSession(['operator_fp' => hash('sha256', 'op-secret')])
            ->get(route('operator.dashboard', ['tab' => 'visitors'] + $query))
            ->assertOk();
    }

    public function test_the_visitors_tab_keeps_boards_and_the_home_page_apart(): void
    {
        $this->tally(0, 'direct', 7, 'SA');
        $this->tally(0, 'google', 2, 'GH', board: 0);
        // Outside the window: never shown.
        $this->tally(80, 'old-site.example', 99, 'NG');

        $boards = $this->visitorsTab()
            ->assertSee('Visits to boards')
            ->assertSee('Saudi Arabia')
            ->assertSee('“Direct” is a typed link')
            ->assertDontSee('Ghana')
            ->assertDontSee('Google')
            // The boards are on the Boards tab, most visited first; not listed twice.
            ->assertDontSee('Test Workspace')
            ->assertDontSee('old-site.example')
            ->viewData('visitors');
        $this->assertSame(7, $boards['total']);
        $this->assertSame(['boards' => 7, 'home' => 2], array_map(fn ($s) => $s['total'], $boards['scopes']));

        $home = $this->visitorsTab(['of' => 'home'])
            ->assertSee('Ghana')
            ->assertSee('Google')
            ->assertDontSee('Saudi Arabia')
            ->assertDontSee('“Direct” is a typed link')
            ->viewData('visitors');
        $this->assertSame(2, $home['total']);
    }

    public function test_the_days_and_lists_add_up_to_the_total(): void
    {
        foreach (['US', 'GB', 'NL', 'KR', 'BE', 'SA', 'RU'] as $i => $country) {
            $this->tally($i * 4, "site{$i}.example", 1, $country);
        }
        $this->tally(29, 'direct', 300, 'GH');

        $visitors = $this->visitorsTab()
            ->assertSee('3 more countries')
            ->assertSee('3 more sources')
            // One visit in 307 is not 1%.
            ->assertSee('&lt;1%', false)
            ->viewData('visitors');

        $this->assertCount(30, $visitors['daily']);
        foreach (['daily' => array_sum($visitors['daily']), 'countries' => $visitors['countries']->sum('total'), 'sources' => $visitors['sources']->sum('total')] as $list => $sum) {
            $this->assertSame(307, $sum, $list);
        }
    }

    public function test_the_change_is_shown_only_against_a_full_month(): void
    {
        $this->tally(0, 'direct', 12);
        $this->tally(45, 'direct', 9);
        $this->visitorsTab()->assertDontSee('30 days before')->assertSee('Last 30 days');

        $this->tally(59, 'direct', 1);
        $this->visitorsTab()->assertSee('Up from 10 in the 30 days before');
    }

    public function test_probable_bots_are_left_out_and_counted_apart(): void
    {
        $this->tally(0, 'direct', 5);
        foreach (['other', '203.0.113.9', 'localhost', 'promoteyoursitewithpinterest.website'] as $source) {
            $this->tally(0, $source, 10);
        }

        $visitors = $this->visitorsTab()
            ->assertSee('Left out: 40 visits across both totals, probably bots.')
            ->assertDontSee('203.0.113.9')
            ->assertDontSee('promoteyoursite')
            ->viewData('visitors');
        $this->assertSame(5, $visitors['total']);

        foreach (['direct', 'google', 'moodle.example.edu', 'latest.example.com', 'localhost.example.com'] as $source) {
            $this->assertFalse(VisitTally::looksAutomated($source), $source);
        }
    }

    public function test_the_visitors_tab_copes_with_nothing_on_boards(): void
    {
        $this->tally(0, 'other', 3);

        $this->visitorsTab()->assertSee('No visits here in the last 30 days.')->assertSee('Left out: 3 visits');
    }

    public function test_logging_in_opens_the_tab_the_link_was_for(): void
    {
        config(['noteshare.operator_secret' => 'op-secret']);
        $tab = ['tab' => 'visitors'];

        $this->get(route('operator.dashboard', $tab))->assertOk()
            ->assertSee('action="'.route('operator.login', $tab).'"', false);
        $this->post(route('operator.login', $tab), ['secret' => 'op-secret'])
            ->assertRedirect(route('operator.dashboard', $tab));
        $this->post(route('operator.login', ['tab' => 'nonsense']), ['secret' => 'op-secret'])
            ->assertRedirect(route('operator.dashboard'));
    }

    public function test_sources_are_written_the_way_their_names_are(): void
    {
        $names = ['whatsapp' => 'WhatsApp', 'chatgpt' => 'ChatGPT', 'google' => 'Google',
            'classroom.google.com' => 'Google Classroom', 'mail.google.com' => 'Gmail', 'docs.google.com' => 'Google Docs',
            'drive.google.com' => 'Google Docs', 'x' => 'X', 'direct' => 'Direct', 'ntp.msn.com' => 'MSN',
            'away.vk.ru' => 'VK', 'vk' => 'VK', 'moodle.example.edu' => 'moodle.example.edu', 'notvk.com' => 'notvk.com'];

        foreach ($names as $source => $label) {
            $this->assertSame($label, VisitTally::sourceLabel($source));
        }
    }

    public function test_google_apps_are_kept_apart_from_google_search(): void
    {
        $this->visit(route('courses.index', $this->wsParams()), ['Referer' => 'https://classroom.google.com/c/123'])->assertOk();
        $this->visit(route('courses.index', $this->wsParams()), ['Referer' => 'https://mail.google.com/'])->assertOk();
        $this->visit(route('courses.index', $this->wsParams()), ['Referer' => 'https://docs.google.com/document/d/1'])->assertOk();
        $this->visit(route('courses.index', $this->wsParams()), ['Referer' => 'https://www.google.co.uk/'])->assertOk();

        $sources = $this->tallies()->pluck('source')->sort()->values()->all();
        $this->assertSame(['gmail', 'google', 'google_classroom', 'google_docs'], $sources);
    }

    public function test_the_visitors_tab_shows_the_30_day_board_funnel(): void
    {
        $this->tally(0, 'direct', 5, 'GB');
        $this->workspace->courses()->first()->materials()->create([
            'section' => 'notes', 'original_filename' => 'a.pdf', 'stored_path' => 'x/a.pdf',
        ]);
        DB::table('board_visit_days')->insert(['workspace_id' => $this->workspace->id, 'day' => now()->toDateString()]);

        $visitors = $this->visitorsTab()
            ->assertSee('1</strong> board created', false)
            ->assertSee('1</strong> with files', false)
            ->assertSee('1</strong> opened by classmates', false)
            ->viewData('visitors');

        $this->assertSame(['created' => 1, 'with_files' => 1, 'shared' => 1], $visitors['funnel']);
    }

    public function test_a_source_stored_as_a_host_joins_its_name(): void
    {
        $this->tally(0, 'vk', 2);
        $this->tally(0, 'away.vk.ru', 3);

        $visitors = $this->visitorsTab()->assertDontSee('away.vk.ru')->viewData('visitors');
        $this->assertSame([['label' => 'VK', 'total' => 5]], $visitors['sources']->all());
    }

    public function test_the_visitors_tab_explains_an_empty_count(): void
    {
        config(['noteshare.operator_secret' => 'op-secret']);

        $this->withSession(['operator_fp' => hash('sha256', 'op-secret')])
            ->get(route('operator.dashboard', ['tab' => 'visitors']))
            ->assertOk()
            ->assertSee('No visits counted yet');
    }
}
