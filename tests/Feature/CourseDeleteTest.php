<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Report;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/**
 * The owner deleting one course, so a class can keep its board link from one
 * semester to the next. A course with files asks for its name, as the board does.
 */
class CourseDeleteTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Storage::fake('local');
        $this->course = Course::create(['code' => 'PHYS 101', 'title' => 'Introductory Physics', 'slug' => 'phys-101', 'position' => 0]);
    }

    private function addFile(string $name, ?Course $course = null): Material
    {
        Storage::disk('local')->put('materials/'.$name, 'x');

        return ($course ?? $this->course)->materials()->create([
            'section' => 'notes',
            'original_filename' => $name,
            'stored_path' => 'materials/'.$name,
            'download_token' => 'dl-'.md5($name.uniqid()),
            'file_size' => 1,
        ]);
    }

    private function deleteCourse(array $data = [], string $slug = 'phys-101', ?Workspace $workspace = null)
    {
        return $this->delete(route('course.destroy', [
            'workspace' => ($workspace ?? $this->workspace)->slug,
            'slug' => $slug,
        ]), $data);
    }

    public function test_the_owner_deletes_an_empty_course_without_typing_its_name(): void
    {
        $this->unlockOwnerSession();

        $this->deleteCourse()
            ->assertRedirect(route('courses.index', $this->wsParams()))
            ->assertSessionHas('created', '“PHYS 101” deleted.');

        $this->assertDatabaseMissing('courses', ['id' => $this->course->id]);
    }

    public function test_a_course_with_files_needs_its_name_typed(): void
    {
        $file = $this->addFile('week1.pdf');
        $this->unlockOwnerSession();

        $this->from(route('courses.index', $this->wsParams()))
            ->deleteCourse(['confirmName' => 'PHYS 102'])
            ->assertRedirect(route('courses.index', $this->wsParams()))
            ->assertSessionHasErrors('confirmCourse');

        $this->assertDatabaseHas('courses', ['id' => $this->course->id]);
        $this->assertDatabaseHas('materials', ['id' => $file->id]);
        Storage::disk('local')->assertExists('materials/week1.pdf');
    }

    public function test_deleting_a_course_removes_its_files_and_reports_and_nothing_else(): void
    {
        $file = $this->addFile('week1.pdf');
        $file->reports()->create(['reason' => 'Wrong course']);
        $other = Course::create(['code' => 'CHEM 101', 'title' => 'Chemistry', 'slug' => 'chem-101', 'position' => 1]);
        $kept = $this->addFile('molecules.pdf', $other);
        $this->unlockOwnerSession();

        // Matched as the board's name is: case and outer spaces don't count.
        $this->deleteCourse(['confirmName' => '  phys 101 '])
            ->assertRedirect(route('courses.index', $this->wsParams()));

        $this->assertDatabaseMissing('courses', ['id' => $this->course->id]);
        $this->assertDatabaseMissing('materials', ['id' => $file->id]);
        $this->assertSame(0, Report::count());
        Storage::disk('local')->assertMissing('materials/week1.pdf');

        $this->assertDatabaseHas('courses', ['id' => $other->id]);
        $this->assertDatabaseHas('materials', ['id' => $kept->id]);
        Storage::disk('local')->assertExists('materials/molecules.pdf');
    }

    public function test_a_visitor_cannot_delete_a_course(): void
    {
        $this->addFile('week1.pdf');

        $this->deleteCourse(['confirmName' => 'PHYS 101'])->assertForbidden();

        $this->assertDatabaseHas('courses', ['id' => $this->course->id]);
        Storage::disk('local')->assertExists('materials/week1.pdf');
    }

    public function test_an_owner_cannot_delete_a_course_on_another_board(): void
    {
        [$other] = Workspace::provision('Other Board');
        $this->actingInWorkspace($other);
        $theirs = Course::create(['code' => 'PHYS 101', 'title' => 'Their Physics', 'slug' => 'phys-101', 'position' => 0]);
        $this->actingInWorkspace($this->workspace);

        // Owner of this board only.
        $this->unlockOwnerSession();
        $this->deleteCourse([], 'phys-101', $other)->assertForbidden();
        $this->assertDatabaseHas('courses', ['id' => $theirs->id]);

        // Same slug on this board: only this board's course goes.
        $this->deleteCourse()->assertRedirect(route('courses.index', $this->wsParams()));
        $this->assertDatabaseMissing('courses', ['id' => $this->course->id]);
        $this->assertDatabaseHas('courses', ['id' => $theirs->id]);
    }

    public function test_an_unknown_course_is_not_found(): void
    {
        $this->unlockOwnerSession();

        $this->deleteCourse([], 'nope-999')->assertNotFound();
    }
}
