<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/**
 * A finished course moved into the board's folded "Past courses", so the list
 * a class scrolls is only what it's taking now. Nothing in the course changes.
 */
class PastCoursesTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        $this->course = Course::create(['code' => 'PHYS 101', 'title' => 'Introductory Physics', 'slug' => 'phys-101', 'position' => 0]);
    }

    private function setPast(mixed $past, ?Workspace $workspace = null, string $slug = 'phys-101')
    {
        return $this->post(route('course.past', [
            'workspace' => ($workspace ?? $this->workspace)->slug,
            'slug' => $slug,
        ]), ['past' => $past]);
    }

    public function test_the_owner_moves_a_course_to_past_courses_for_everyone(): void
    {
        $this->unlockOwnerSession();

        $this->setPast(true)
            ->assertRedirect(route('courses.index', $this->wsParams()))
            ->assertSessionHas('created', '“PHYS 101” moved to past courses.');

        session()->forget($this->workspace->ownerSessionKey());
        $this->get(route('courses.index', $this->wsParams()))
            ->assertInertia(fn ($page) => $page->where('isOwner', false)->where('courses.0.past', true));
        // A link shared before still opens it.
        $this->get(route('course.show', $this->wsParams(['slug' => 'phys-101'])))->assertOk();
    }

    public function test_a_course_moved_back_comes_last_among_the_current_ones(): void
    {
        Course::create(['code' => 'CHEM 101', 'title' => 'Chemistry', 'slug' => 'chem-101', 'position' => 1]);
        $this->unlockOwnerSession();
        $this->setPast(true);

        $this->setPast(false)->assertSessionHas('created', '“PHYS 101” is back in your courses.');

        $this->get(route('courses.index', $this->wsParams()))
            ->assertInertia(fn ($page) => $page
                ->where('courses.0.code', 'CHEM 101')
                ->where('courses.1.code', 'PHYS 101')
                ->where('courses.1.past', false));
    }

    public function test_asking_for_what_it_already_is_changes_nothing(): void
    {
        Course::create(['code' => 'CHEM 101', 'title' => 'Chemistry', 'slug' => 'chem-101', 'position' => 1]);
        $this->unlockOwnerSession();

        // A double tap on "Move back" must not send a current course to the end.
        $this->setPast(false)->assertRedirect();

        $this->assertSame(0, $this->course->fresh()->position);
    }

    public function test_a_visitor_cannot_move_a_course(): void
    {
        $this->setPast(true)->assertForbidden();

        $this->assertNull($this->course->fresh()->past_at);
    }

    public function test_an_owner_cannot_move_a_course_on_another_board(): void
    {
        [$other] = Workspace::provision('Other Board');
        $this->actingInWorkspace($other);
        $theirs = Course::create(['code' => 'PHYS 101', 'title' => 'Their Physics', 'slug' => 'phys-101', 'position' => 0]);
        Course::create(['code' => 'LAW 1', 'title' => 'Law', 'slug' => 'law-1', 'position' => 1]);
        $this->actingInWorkspace($this->workspace);
        $this->unlockOwnerSession();

        $this->setPast(true, $other)->assertForbidden();
        // Their course's slug, asked for on this board.
        $this->setPast(true, slug: 'law-1')->assertNotFound();
        // The same slug on both boards moves only this board's course.
        $this->setPast(true)->assertRedirect();

        $this->assertNull(Course::withoutWorkspaceScope()->find($theirs->id)->past_at);
        $this->assertNotNull(Course::withoutWorkspaceScope()->find($this->course->id)->past_at);
    }

    public function test_it_needs_a_yes_or_no(): void
    {
        $this->unlockOwnerSession();

        $this->setPast('later')->assertSessionHasErrors('past');

        $this->assertNull($this->course->fresh()->past_at);
    }

    public function test_search_still_finds_a_past_course(): void
    {
        $this->course->forceFill(['past_at' => now()])->save();

        $this->get(route('courses.index', $this->wsParams(['search' => 'physics'])))
            ->assertInertia(fn ($page) => $page->has('courses', 1)->where('courses.0.past', true));
    }

    public function test_agents_get_past_courses_under_their_own_heading(): void
    {
        $agent = ['Accept' => 'text/markdown'];
        $this->course->forceFill(['past_at' => now()])->save();
        $this->assertStringContainsString("## Courses\n\nNo current courses.\n\n## Past courses\n\n- [PHYS 101",
            $this->get(route('courses.index', $this->wsParams()), $agent)->getContent());

        Course::create(['code' => 'CHEM 101', 'title' => 'Chemistry', 'slug' => 'chem-101', 'position' => 1]);
        $body = $this->get(route('courses.index', $this->wsParams()), $agent)->getContent();
        $this->assertLessThan(strpos($body, '## Past courses'), strpos($body, 'CHEM 101'));
        $this->assertGreaterThan(strpos($body, '## Past courses'), strpos($body, 'PHYS 101'));
    }
}
