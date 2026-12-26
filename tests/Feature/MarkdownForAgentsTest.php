<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use App\Support\HtmlToMarkdown;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/**
 * Agents that ask with Accept: text/markdown get the public pages, and any
 * board they were given the link to, as Markdown. Browsers get HTML as before.
 */
class MarkdownForAgentsTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private const AGENT = ['Accept' => 'text/markdown, text/html;q=0.9, */*;q=0.8'];

    private const BROWSER = ['Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'];

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        $this->course = Course::create(['code' => 'ECON 201', 'title' => 'Microeconomics', 'slug' => 'econ-201', 'position' => 0]);
    }

    private function addFile(string $name, ?string $title = null, string $section = 'notes'): Material
    {
        return $this->course->materials()->create([
            'section' => $section,
            'title' => $title,
            'original_filename' => $name,
            'stored_path' => 'materials/'.$name,
            'download_token' => 'dl-'.md5($name),
            'manage_token' => str_repeat('m', 30).substr(md5($name), 0, 10),
            'file_size' => 655360,
        ]);
    }

    public function test_public_pages_answer_in_markdown_when_asked(): void
    {
        foreach (['welcome', 'about', 'lecturers', 'schools', 'privacy', 'terms'] as $name) {
            $response = $this->get(route($name), self::AGENT)->assertOk();

            $this->assertStringStartsWith('text/markdown', $response->headers->get('Content-Type'), $name);
            $body = $response->getContent();
            $this->assertMatchesRegularExpression('/^# \S/m', $body, "{$name} keeps its heading");
            $this->assertStringNotContainsString('<svg', $body, $name);
            $this->assertStringNotContainsString('class="', $body, $name);
        }

        // Links come out whole, from APP_URL.
        $this->get('/', self::AGENT)->assertSee('[Create a board]('.route('start').')', false);
    }

    public function test_browsers_still_get_html_and_both_forms_vary_by_accept(): void
    {
        $html = $this->get('/', self::BROWSER)->assertOk();
        $this->assertStringStartsWith('text/html', $html->headers->get('Content-Type'));
        $this->assertContains('Accept', $html->headers->all('vary'));

        $markdown = $this->get('/', self::AGENT);
        $this->assertContains('Accept', $markdown->headers->all('vary'));

        // No Accept header at all is a browser too.
        $this->assertStringStartsWith('text/html', $this->get('/')->headers->get('Content-Type'));
    }

    public function test_inertia_visits_never_get_markdown(): void
    {
        $request = Request::create('/', 'GET', server: ['HTTP_ACCEPT' => 'text/markdown', 'HTTP_X_INERTIA' => 'true']);
        $this->assertFalse(Markdown::wanted($request));

        $request = Request::create('/', 'POST', server: ['HTTP_ACCEPT' => 'text/markdown']);
        $this->assertFalse(Markdown::wanted($request));
    }

    public function test_the_home_page_points_agents_to_llms_txt(): void
    {
        $this->get('/', self::BROWSER)->assertHeader('Link', '</llms.txt>; rel="describedby"');
    }

    public function test_markdown_keeps_what_a_screen_reader_hears_on_a_wide_screen(): void
    {
        $html = <<<'HTML'
            <html><body><a href="#main-content">Skip</a><div id="main-content">
            <h1>Title <svg aria-hidden="true"><path/></svg></h1>
            <p>Plain *stars* and [brackets], a <a href="/terms">relative link</a> and <strong>bold</strong> words.</p>
            <figure role="img" aria-label="A chat about notes"><p>Ama</p><p>9:41</p></figure>
            <ol><li class="flex gap-3"><span>1</span><span>Open the file.</span></li><li class="flex gap-3"><span>2</span><span>Tap Report.</span></li></ol>
            <table>
                <thead><tr class="hidden sm:table-row"><th>Task</th><th>Tool</th></tr></thead>
                <tbody>
                    <tr class="sm:hidden"><th colspan="2">Phone copy</th></tr>
                    <tr><th class="hidden sm:table-cell">Find slides</th><td><span class="sm:hidden">Tool</span><svg aria-hidden="true"></svg><span class="sr-only">Yes</span></td></tr>
                </tbody>
            </table>
            <form><label>Email</label><input name="email"><button>Send</button></form>
            </div><footer>Footer links</footer></body></html>
            HTML;

        $markdown = (new HtmlToMarkdown('https://slipnote.test'))->convert($html);

        $this->assertSame(implode("\n", [
            '# Title',
            '',
            'Plain \*stars\* and \[brackets\], a [relative link](https://slipnote.test/terms) and **bold** words.',
            '',
            '_Picture: A chat about notes_',
            '',
            '1. Open the file.',
            '2. Tap Report.',
            '',
            '| Task | Tool |',
            '| --- | --- |',
            '| Find slides | Yes |',
            '',
            '_There’s a form here. Open the page in a browser to fill it in._',
        ])."\n", $markdown);
    }

    public function test_a_board_lists_its_courses(): void
    {
        $this->addFile('week1.pdf');
        Course::create(['code' => 'Biology', 'title' => 'Biology', 'slug' => 'biology', 'position' => 1]);

        $response = $this->get(route('courses.index', $this->wsParams()), self::AGENT)->assertOk();

        $this->assertStringStartsWith('text/markdown', $response->headers->get('Content-Type'));
        $this->assertContains('Accept', $response->headers->all('vary'));
        $body = $response->getContent();
        $this->assertStringStartsWith("# Test Workspace\n", $body);
        $this->assertStringContainsString('- [ECON 201: Microeconomics]('.route('course.show', $this->wsParams(['slug' => 'econ-201'])).') · 1 file', $body);
        $this->assertStringContainsString('- [Biology]('.route('course.show', $this->wsParams(['slug' => 'biology'])).') · no files yet', $body);
    }

    public function test_a_course_lists_its_files_with_download_links_and_nothing_private(): void
    {
        $file = $this->addFile('ama.pdf', 'Ama’s notes');
        $this->addFile('elasticity.pptx', null, 'slides');

        // Even in owner mode, the Markdown is what any visitor sees.
        $this->unlockOwnerSession();
        $body = $this->get(route('course.show', $this->wsParams(['slug' => 'econ-201'])), self::AGENT)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("## Notes\n\n- [Ama’s notes](".$file->downloadUrl().') · PDF · 640 KB · added ', $body);
        $this->assertStringContainsString("## Slides\n\n- [elasticity](", $body);
        $this->assertStringContainsString("## Past papers\n\nNo files yet.", $body);
        $this->assertStringContainsString('[All notes in one zip]('.route('course.download-section', $this->wsParams(['slug' => 'econ-201', 'section' => 'notes'])).')', $body);

        $this->assertStringNotContainsString($file->manage_token, $body);
        $this->assertStringNotContainsString('/materials/', $body);
        $this->assertStringNotContainsString('owner', strtolower($body));
    }

    public function test_names_people_typed_cannot_become_links(): void
    {
        $this->addFile('x.pdf', '[Open me](https://evil.example) <b>');

        $this->get(route('course.show', $this->wsParams(['slug' => 'econ-201'])), self::AGENT)
            ->assertOk()
            ->assertSee('[\[Open me\](https://evil.example) \<b\>](', false);
    }

    public function test_a_course_on_another_board_is_not_found_as_markdown_either(): void
    {
        [$other] = Workspace::provision('Other Board');
        $this->actingInWorkspace($other);
        Course::create(['code' => 'SECRET 1', 'title' => 'Theirs', 'slug' => 'secret-1', 'position' => 0]);
        $this->actingInWorkspace($this->workspace);

        $this->get(route('course.show', $this->wsParams(['slug' => 'secret-1'])), self::AGENT)->assertNotFound();
        $this->assertStringNotContainsString(
            'SECRET 1',
            $this->get(route('courses.index', $this->wsParams()), self::AGENT)->getContent(),
        );
    }

    public function test_robots_txt_signals_and_allows_llms_txt(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString("User-agent: *\nContent-Signal: search=yes, ai-input=yes, ai-train=no\n", $robots);
        $this->assertStringContainsString("Allow: /llms.txt$\n", $robots);
        $this->assertStringContainsString("Disallow: /\n", $robots);

        // Training crawlers get a group of their own that shuts them out entirely.
        foreach (['GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended'] as $bot) {
            $this->assertMatchesRegularExpression("/User-agent: {$bot}\n(User-agent: [^\n]+\n)*Disallow: \/\n/", $robots, $bot);
        }
    }

    public function test_llms_txt_links_only_to_pages_that_exist(): void
    {
        $llms = file_get_contents(public_path('llms.txt'));
        $this->assertStringStartsWith("# SlipNote\n\n> ", $llms);

        preg_match_all('/\]\(https:\/\/slipnote\.co([^)]*)\)/', $llms, $links);
        $this->assertNotEmpty($links[1]);
        foreach ($links[1] as $path) {
            try {
                $route = app('router')->getRoutes()->match(Request::create($path ?: '/'));
            } catch (HttpException) {
                $this->fail("llms.txt links to {$path}, which no route serves.");
            }
            // Any one-word path would pass as a board's address: each link must be a page of its own.
            $this->assertNotSame('courses.index', $route->getName(), "llms.txt links to {$path}, which is no page of the site.");
        }
    }
}
