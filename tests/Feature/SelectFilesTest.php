<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/** Files ticked on the course page: anyone downloads them, the owner moves them. */
class SelectFilesTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Storage::fake('local');
        $this->course = Course::create(['code' => 'BIO 101', 'title' => 'Cell Biology', 'slug' => 'bio-101']);
    }

    private function addFile(string $name, string $section = 'notes', ?Course $course = null, bool $pinned = false): Material
    {
        $path = 'materials/'.uniqid().$name;
        Storage::disk('local')->put($path, 'x');
        $m = ($course ?? $this->course)->materials()->create([
            'section' => $section,
            'original_filename' => $name,
            'stored_path' => $path,
            'download_token' => 'dl-'.md5($path),
            'file_size' => 1,
        ]);
        $m->forceFill(['position' => 4, 'pinned_at' => $pinned ? now() : null])->save();

        return $m;
    }

    /** A course with one file on somebody else's board. */
    private function fileOnAnotherBoard(): Material
    {
        [$other] = Workspace::provision('Another Board');
        $this->actingInWorkspace($other);
        $theirs = $this->addFile('theirs.pdf', 'notes', Course::create(['code' => 'BIO 101', 'title' => 'Theirs', 'slug' => 'bio-101']));
        $this->actingInWorkspace($this->workspace);

        return $theirs;
    }

    private function move(array $files, string $to)
    {
        return $this->post(route('course.bulk-move', $this->wsParams(['slug' => 'bio-101'])), [
            'section' => $to,
            'ids' => array_map(fn ($m) => $m->id, $files),
        ]);
    }

    private function download(string|array $ids)
    {
        return $this->get(route('course.download-selected', $this->wsParams(['slug' => 'bio-101', 'ids' => $ids])));
    }

    private function namesInZip($response): array
    {
        $zip = new \ZipArchive;
        $zip->open($response->assertOk()->baseResponse->getFile()->getPathname());
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->sort()->values()->all();
        $zip->close();

        return $names;
    }

    // --- Download ---

    public function test_anyone_downloads_just_the_files_they_ticked(): void
    {
        $a = $this->addFile('a.pdf');
        $this->addFile('b.pdf');
        $c = $this->addFile('c.pdf');

        $res = $this->download("{$a->id}-{$c->id}")->assertDownload('bio-101-files.zip');

        $this->assertSame(['BIO 101 - a.pdf', 'BIO 101 - c.pdf'], $this->namesInZip($res));
    }

    public function test_files_from_different_sections_get_a_folder_each(): void
    {
        $note = $this->addFile('week 1.pdf');
        $slide = $this->addFile('week 1.pdf', 'slides');

        $this->assertSame(
            ['Notes/BIO 101 - week 1.pdf', 'Slides/BIO 101 - week 1.pdf'],
            $this->namesInZip($this->download("{$note->id}-{$slide->id}")),
        );
    }

    public function test_a_ticked_download_leaves_out_files_from_other_courses_and_boards(): void
    {
        $mine = $this->addFile('mine.pdf');
        $elsewhere = $this->addFile('elsewhere.pdf', 'notes', Course::create(['code' => 'CHEM 1', 'title' => 'Chem', 'slug' => 'chem-1']));
        $theirs = $this->fileOnAnotherBoard();

        $this->assertSame(['BIO 101 - mine.pdf'], $this->namesInZip($this->download("{$mine->id}-{$elsewhere->id}-{$theirs->id}")));
        $this->download("{$elsewhere->id}-{$theirs->id}")->assertNotFound();
    }

    public function test_a_ticked_download_needs_real_ids_and_not_too_many(): void
    {
        $this->addFile('a.pdf');

        $this->download('')->assertNotFound();
        $this->download('abc--x')->assertNotFound();
        $this->download(['1', '2'])->assertNotFound();
        $this->download(implode('-', range(1, Material::MAX_SELECTED_DOWNLOAD + 1)))->assertStatus(422);
    }

    public function test_ticked_downloads_share_the_section_downloads_limit(): void
    {
        $a = $this->addFile('a.pdf');
        $section = route('course.download-section', $this->wsParams(['slug' => 'bio-101', 'section' => 'notes']));

        for ($i = 0; $i < 5; $i++) {
            $this->get($section)->assertOk();
            $this->download((string) $a->id)->assertOk();
        }

        $this->download((string) $a->id)->assertStatus(429);
        $this->get($section)->assertStatus(429);
    }

    // --- Move ---

    public function test_the_owner_moves_ticked_files_to_another_section(): void
    {
        $a = $this->addFile('a.pdf');
        $b = $this->addFile('b.pdf', 'past_papers');
        $stays = $this->addFile('stays.pdf');
        $there = $this->addFile('there.pdf', 'slides');
        $this->unlockOwnerSession();

        $this->move([$a, $b, $there], 'slides')->assertRedirect()->assertSessionHas('notice', '2 files moved to Slides');

        $this->assertSame('slides', $a->fresh()->section);
        $this->assertSame('slides', $b->fresh()->section);
        $this->assertSame('notes', $stays->fresh()->section);
        // The moved ones lead their new section; the one already there keeps its place.
        $this->assertNull($a->fresh()->position);
        $this->assertSame(4, (int) $there->fresh()->position);
    }

    public function test_a_file_dropped_at_a_spot_in_another_section_stays_there(): void
    {
        $first = $this->addFile('one.pdf', 'slides');
        $second = $this->addFile('two.pdf', 'slides');
        $moved = $this->addFile('notes.pdf');
        $bystander = $this->addFile('other-notes.pdf');
        $theirs = $this->fileOnAnotherBoard();
        $this->unlockOwnerSession();

        $this->post(route('course.bulk-move', $this->wsParams(['slug' => 'bio-101'])), [
            'section' => 'slides',
            'ids' => [$moved->id],
            'order' => [$first->id, $moved->id, $second->id, $bystander->id, $theirs->id],
        ])->assertRedirect(route('course.show', $this->wsParams(['slug' => 'bio-101'])))
            ->assertSessionHas('notice', '1 file moved to Slides');

        $this->assertSame('slides', $moved->fresh()->section);
        $this->assertSame([0, 1, 2], [$first->fresh()->position, $moved->fresh()->position, $second->fresh()->position]);
        // Ids from another section or board are skipped.
        $this->assertSame(['notes', 4], [$bystander->fresh()->section, $bystander->fresh()->position]);
        $this->assertSame(4, $theirs->fresh()->position);
    }

    public function test_moving_pinned_files_never_overfills_a_sections_pins(): void
    {
        $this->addFile('p1.pdf', 'slides', null, true);
        $this->addFile('p2.pdf', 'slides', null, true);
        $a = $this->addFile('a.pdf', 'notes', null, true);
        $b = $this->addFile('b.pdf', 'notes', null, true);
        $this->unlockOwnerSession();

        $this->move([$a, $b], 'slides')
            ->assertSessionHas('notice', '2 files moved to Slides, 1 unpinned. Slides can have 3 pinned.');

        $this->assertSame(3, $this->course->materials()->where('section', 'slides')->whereNotNull('pinned_at')->count());
    }

    public function test_moving_files_already_there_changes_nothing(): void
    {
        $a = $this->addFile('a.pdf', 'slides', null, true);
        $this->unlockOwnerSession();

        $this->move([$a], 'slides')->assertSessionHas('notice', 'Already in Slides');
        // As from a tab left open since it was moved: its old order isn't saved either.
        $this->post(route('course.bulk-move', $this->wsParams(['slug' => 'bio-101'])), ['section' => 'slides', 'ids' => [$a->id], 'order' => [$a->id]])
            ->assertSessionHas('notice', 'Already in Slides');

        $this->assertNotNull($a->fresh()->pinned_at);
        $this->assertSame(4, $a->fresh()->position);
    }

    public function test_only_the_owner_moves_files_and_only_to_a_real_section(): void
    {
        $a = $this->addFile('a.pdf');

        $this->move([$a], 'slides')->assertForbidden();
        $this->unlockOwnerSession();
        $this->move([$a], 'videos')->assertSessionHasErrors('section');

        $this->assertSame('notes', $a->fresh()->section);
    }

    public function test_owning_one_board_cannot_move_a_file_on_another(): void
    {
        $theirs = $this->fileOnAnotherBoard();
        $this->unlockOwnerSession();

        $this->move([$theirs], 'slides')->assertSessionHas('notice', 'Already in Slides');

        $this->assertDatabaseHas('materials', ['id' => $theirs->id, 'section' => 'notes']);
    }

    public function test_a_move_leaves_out_files_from_the_boards_other_courses(): void
    {
        $elsewhere = $this->addFile('elsewhere.pdf', 'notes', Course::create(['code' => 'CHEM 1', 'title' => 'Chem', 'slug' => 'chem-1']));
        $this->unlockOwnerSession();

        $this->move([$elsewhere], 'slides')->assertSessionHas('notice', 'Already in Slides');

        $this->assertSame('notes', $elsewhere->fresh()->section);
    }

    public function test_owning_one_board_opens_nothing_on_another(): void
    {
        $theirs = $this->fileOnAnotherBoard();
        $other = Workspace::where('name', 'Another Board')->firstOrFail();
        $this->unlockOwnerSession();
        $there = ['workspace' => $other->slug, 'slug' => 'bio-101'];

        $this->post(route('course.bulk-move', $there), ['section' => 'slides', 'ids' => [$theirs->id], 'order' => [$theirs->id]])->assertForbidden();
        $this->post(route('course.reorder', $there), ['section' => 'notes', 'ids' => [$theirs->id]])->assertForbidden();

        $this->assertDatabaseHas('materials', ['id' => $theirs->id, 'section' => 'notes', 'position' => 4]);
    }
}
