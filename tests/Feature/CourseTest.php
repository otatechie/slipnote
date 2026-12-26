<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

class CourseTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
    }

    public function test_the_list_page_renders_existing_courses(): void
    {
        Course::create(['code' => 'MATH 251', 'title' => 'Calculus II', 'slug' => 'math-251']);
        Course::create(['code' => 'PHYS 101', 'title' => 'Intro Physics', 'slug' => 'phys-101']);

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CoursesPage')
                ->has('courses', 2)
            );
    }

    public function test_create_form_is_hidden_for_non_owners(): void
    {
        // Non-owner sees isOwner=false in props
        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CoursesPage')
                ->where('isOwner', false)
            );
    }

    public function test_inertia_requests_work_with_route_middleware(): void
    {
        // Regression: tenant is resolved from the route binding before the controller runs.
        Course::create(['code' => 'MATH 251', 'title' => 'Calc', 'slug' => 'math-251']);

        $this->get(route('courses.index', array_merge($this->wsParams(), ['search' => 'math'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('courses', 1));
    }

    public function test_share_button_is_available_to_everyone_and_does_not_leak_owner_secret(): void
    {
        $page = $this->get(route('courses.index', $this->wsParams()))
            ->assertOk();

        // The owner secret must not appear in the JSON response
        $content = $page->getContent();
        $this->assertStringNotContainsString($this->ownerSecret, $content);
    }

    public function test_empty_board_tells_a_non_owner_how_courses_get_added(): void
    {
        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CoursesPage')
                ->where('totalCourses', 0)
                ->where('isOwner', false)
            );
    }

    public function test_returning_owner_can_unlock_with_the_raw_secret(): void
    {
        $this->post(
            route('courses.unlock', $this->wsParams()),
            ['ownerInput' => $this->ownerSecret]
        )->assertRedirect(route('courses.index', $this->wsParams()));

        $this->assertTrue($this->workspace->fresh()->sessionIsOwner());
    }

    public function test_returning_owner_can_unlock_by_pasting_the_full_owner_link(): void
    {
        $ownerUrl = route('courses.index', $this->wsParams()).'?owner='.$this->ownerSecret;

        $this->post(
            route('courses.unlock', $this->wsParams()),
            ['ownerInput' => $ownerUrl]
        )->assertRedirect(route('courses.index', $this->wsParams()));

        $this->assertTrue($this->workspace->fresh()->sessionIsOwner());
    }

    public function test_owner_query_link_unlocks_then_redirects_to_the_clean_workspace_url(): void
    {
        $this->get(route('courses.index', $this->wsParams()).'?owner='.$this->ownerSecret)
            ->assertRedirect(route('courses.index', $this->wsParams()));

        $this->assertTrue($this->workspace->fresh()->sessionIsOwner());
    }

    public function test_owner_can_lock_the_board_to_leave_owner_mode(): void
    {
        $this->unlockOwnerSession();
        $this->assertTrue($this->workspace->fresh()->sessionIsOwner());

        $this->post(route('courses.lock', $this->wsParams()))->assertRedirect();

        $this->assertFalse($this->workspace->fresh()->sessionIsOwner());
    }

    public function test_a_wrong_owner_secret_is_rejected_and_does_not_unlock(): void
    {
        $this->post(
            route('courses.unlock', $this->wsParams()),
            ['ownerInput' => 'definitely-not-the-secret']
        )->assertSessionHasErrors(['ownerInput']);

        $this->assertFalse($this->workspace->fresh()->sessionIsOwner());
    }

    public function test_owner_unlock_affordance_is_hidden_once_in_owner_mode(): void
    {
        $this->unlockOwnerSession();

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('isOwner', true));
    }

    public function test_empty_board_prompts_the_owner_to_add_the_first_course(): void
    {
        $this->unlockOwnerSession();

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('isOwner', true)
                ->where('totalCourses', 0)
            );
    }

    public function test_owner_sees_the_create_form_and_can_create_a_course(): void
    {
        $this->unlockOwnerSession();

        $this->post(route('courses.store', $this->wsParams()), [
            'code' => 'PHYS 101',
            'title' => 'Introductory Physics',
        ])->assertRedirect();

        $course = Course::firstWhere('code', 'PHYS 101');
        $this->assertNotNull($course);
        $this->assertSame('phys-101', $course->slug);
        $this->assertSame('Introductory Physics', $course->title);
        $this->assertSame($this->workspace->id, $course->workspace_id);
    }

    public function test_a_non_owner_cannot_create_even_by_calling_the_action(): void
    {
        $this->post(route('courses.store', $this->wsParams()), [
            'code' => 'HACK 999',
            'title' => 'Sneaky',
        ])->assertForbidden();

        $this->assertSame(0, Course::count());
    }

    public function test_a_duplicate_code_in_the_same_board_is_rejected(): void
    {
        Course::create(['code' => 'PHYS 101', 'title' => 'First', 'slug' => 'phys-101']);

        $this->unlockOwnerSession();

        // Same code (case-insensitive) in the same board is blocked.
        $this->post(route('courses.store', $this->wsParams()), [
            'code' => 'phys 101',
            'title' => 'Second section',
        ])->assertSessionHasErrors(['code']);

        $this->assertSame(1, Course::count());
    }

    public function test_distinct_codes_that_slugify_the_same_still_get_a_unique_slug(): void
    {
        // "PHYS-101" and "PHYS 101" are different codes but slugify identically;
        // the unique-slug plumbing must still keep their URLs distinct.
        Course::create(['code' => 'PHYS 101', 'title' => 'First', 'slug' => 'phys-101']);

        $this->unlockOwnerSession();

        $this->post(route('courses.store', $this->wsParams()), [
            'code' => 'PHYS-101',
            'title' => 'Different code',
        ])->assertSessionHasNoErrors();

        $this->assertSame('phys-101-2', Course::where('title', 'Different code')->value('slug'));
    }

    public function test_a_created_course_is_reachable_at_its_page(): void
    {
        $this->unlockOwnerSession();

        $this->post(route('courses.store', $this->wsParams()), [
            'code' => 'CHEM 110',
            'title' => 'General Chemistry',
        ]);

        $this->get(route('course.show', $this->wsParams(['slug' => 'chem-110'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CoursePage')
                ->where('course.code', 'CHEM 110')
            );
    }

    public function test_search_filters_courses_by_code_and_title(): void
    {
        Course::create(['code' => 'MATH 251', 'title' => 'Calculus II', 'slug' => 'math-251']);
        Course::create(['code' => 'PHYS 101', 'title' => 'Intro Physics', 'slug' => 'phys-101']);
        Course::create(['code' => 'CHEM 110', 'title' => 'General Chemistry', 'slug' => 'chem-110']);

        $this->get(route('courses.index', array_merge($this->wsParams(), ['search' => 'phys'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', 'PHYS 101')
            );

        // matches on title too
        $this->get(route('courses.index', array_merge($this->wsParams(), ['search' => 'chemistry'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('courses', 1)
                ->where('courses.0.code', 'CHEM 110')
            );
    }

    public function test_a_course_with_no_files_shows_zero_materials_count(): void
    {
        Course::create(['code' => 'NEW 100', 'title' => 'Brand New', 'slug' => 'new-100']);

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('courses.0.materials_count', 0)
            );
    }

    public function test_no_search_box_shown_via_prop_threshold(): void
    {
        // The prop totalCourses drives the Vue v-if for search; assert the prop value.
        Course::create(['code' => 'MATH 251', 'title' => 'Calculus II', 'slug' => 'math-251']);

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('totalCourses', 1));
    }

    public function test_active_sort_orders_courses_by_most_recent_upload(): void
    {
        $old = Course::create(['code' => 'OLD 100', 'title' => 'Old', 'slug' => 'old-100']);
        $fresh = Course::create(['code' => 'ZZZ 999', 'title' => 'Fresh', 'slug' => 'zzz-999']);

        $m1 = $old->materials()->create(['section' => 'notes', 'original_filename' => 'a.pdf', 'stored_path' => 'x/a.pdf']);
        $m1->forceFill(['created_at' => now()->subMonth()])->saveQuietly();
        $m2 = $fresh->materials()->create(['section' => 'notes', 'original_filename' => 'b.pdf', 'stored_path' => 'x/b.pdf']);
        $m2->forceFill(['created_at' => now()])->saveQuietly();

        // Sort "active": ZZZ 999 (just uploaded) should be first
        $this->get(route('courses.index', array_merge($this->wsParams(), ['sort' => 'active'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('courses.0.code', 'ZZZ 999')
                ->where('courses.1.code', 'OLD 100')
            );

        // A–Z flips it back to alphabetical
        $this->get(route('courses.index', array_merge($this->wsParams(), ['sort' => 'az'])))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('courses.0.code', 'OLD 100')
                ->where('courses.1.code', 'ZZZ 999')
            );
    }

    public function test_owner_can_edit_a_course_without_changing_its_slug(): void
    {
        Course::create(['code' => 'PHYS 101', 'title' => 'Intro Physics', 'slug' => 'phys-101']);

        $this->unlockOwnerSession();

        $this->put(route('courses.update', $this->wsParams(['slug' => 'phys-101'])), [
            'code' => 'PHYS 102',
            'title' => 'Intermediate Physics',
        ])->assertRedirect(route('courses.index', $this->wsParams()));

        $course = Course::firstWhere('slug', 'phys-101');
        $this->assertSame('PHYS 102', $course->code);
        $this->assertSame('Intermediate Physics', $course->title);
        $this->assertSame('phys-101', $course->slug); // shareable link stays valid
    }

    public function test_a_non_owner_cannot_edit_even_by_calling_the_action(): void
    {
        Course::create(['code' => 'PHYS 101', 'title' => 'Intro Physics', 'slug' => 'phys-101']);

        $this->put(route('courses.update', $this->wsParams(['slug' => 'phys-101'])), [
            'code' => 'HACK 999',
            'title' => 'Sneaky',
        ])->assertForbidden();

        $this->assertSame('PHYS 101', Course::firstWhere('slug', 'phys-101')->code);
    }

    public function test_editing_a_course_validates_required_fields(): void
    {
        Course::create(['code' => 'PHYS 101', 'title' => 'Intro Physics', 'slug' => 'phys-101']);

        $this->unlockOwnerSession();

        // The name is required; the code is optional.
        $this->put(route('courses.update', $this->wsParams(['slug' => 'phys-101'])), [
            'code' => '',
            'title' => '',
        ])->assertSessionHasErrors(['title'])->assertSessionDoesntHaveErrors(['code']);
    }

    public function test_a_course_can_be_just_a_name(): void
    {
        // A school subject has no code: the name stands in, so pages and links work as before.
        $this->unlockOwnerSession();

        $this->post(route('courses.store', $this->wsParams()), [
            'code' => '',
            'title' => 'Biology',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $course = Course::firstWhere('title', 'Biology');
        $this->assertSame('Biology', $course->code);
        $this->assertSame('biology', $course->slug);
    }

    public function test_clearing_a_code_on_edit_leaves_the_name_as_the_code(): void
    {
        Course::create(['code' => 'BIO 9', 'title' => 'Biology', 'slug' => 'bio-9']);

        $this->unlockOwnerSession();

        $this->put(route('courses.update', $this->wsParams(['slug' => 'bio-9'])), [
            'code' => '',
            'title' => 'Biology',
        ])->assertSessionHasNoErrors();

        $course = Course::firstWhere('slug', 'bio-9');
        $this->assertSame('Biology', $course->code);
    }

    public function test_a_name_only_course_is_still_unique_on_its_board(): void
    {
        Course::create(['code' => 'Biology', 'title' => 'Biology', 'slug' => 'biology']);

        $this->unlockOwnerSession();

        // With no code, the clash is the name's, so the error sits on the name field.
        $this->post(route('courses.store', $this->wsParams()), [
            'code' => '',
            'title' => 'biology',
        ])->assertSessionHasErrors(['title']);

        $this->assertSame(1, Course::count());
    }

    public function test_the_same_name_on_another_board_does_not_clash(): void
    {
        [$other] = Workspace::provision('Other class');
        $this->actingInWorkspace($other);
        Course::create(['code' => 'Biology', 'title' => 'Biology', 'slug' => 'biology']);
        $this->actingInWorkspace($this->workspace);

        $this->unlockOwnerSession();

        $this->post(route('courses.store', $this->wsParams()), [
            'code' => '',
            'title' => 'Biology',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Course::where('title', 'Biology')->count());
    }

    public function test_a_course_with_files_has_a_materials_max_created_at(): void
    {
        $course = Course::create(['code' => 'MATH 251', 'title' => 'Calculus II', 'slug' => 'math-251']);
        $course->materials()->create(['section' => 'notes', 'original_filename' => 'a.pdf', 'stored_path' => 'x/a.pdf']);

        $this->get(route('courses.index', $this->wsParams()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->whereNot('courses.0.materials_max_created_at', null)
            );
    }

    public function test_a_duplicate_is_caught_in_any_alphabet(): void
    {
        $this->unlockOwnerSession();
        $store = fn (string $title) => $this->post(route('courses.store', $this->wsParams()), ['title' => $title]);

        $store('Физика')->assertSessionHasNoErrors();
        $store('Физика')->assertSessionHasErrors(['title']);
        $store('физика')->assertSessionHasErrors(['title']);
        $this->assertSame(1, Course::count());

        // Saving a course under its own name is not a duplicate of itself.
        $this->put(route('courses.update', $this->wsParams(['slug' => Course::value('slug')])), ['title' => 'Физика'])
            ->assertSessionHasNoErrors();
    }

    public function test_non_latin_course_codes_are_accepted(): void
    {
        $this->unlockOwnerSession();

        foreach ([
            ['قصد 201', 'الاقتصاد الجزئي'],
            ['ЭКОН 201', 'Микроэкономика'],
            ['経済101', '経済学入門'],
        ] as [$code, $title]) {
            $this->post(route('courses.store', $this->wsParams()), [
                'code' => $code,
                'title' => $title,
            ])->assertSessionHasNoErrors();
        }

        // Digits-only codes still fail the letter check.
        $this->post(route('courses.store', $this->wsParams()), [
            'code' => '101',
            'title' => 'Numbers only',
        ])->assertSessionHasErrors(['code']);

        $this->assertSame(3, Course::count());
    }
}
