<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use App\Support\ShortAge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The course page builds its rows without route() or Carbon per file; what it sends must still match them. */
class CoursePageRowsTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->workspace] = Workspace::provision('Biology 101');
        $this->course = $this->workspace->courses()->create(['code' => 'BIO 101', 'title' => 'Cells', 'slug' => 'bio-101', 'position' => 0]);
    }

    private function file(string $name, array $with = []): Material
    {
        return $this->course->materials()->create($with + [
            'section' => 'notes',
            'original_filename' => $name,
            'stored_path' => 'materials/'.Str::random(8),
            'manage_token' => Str::random(40),
            'download_token' => Str::random(40),
            'file_size' => 10,
        ]);
    }

    private function row(Material $material): array
    {
        $rows = null;
        $this->get(route('course.show', ['workspace' => $this->workspace->slug, 'slug' => $this->course->slug]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$rows) {
                $rows = $page->toArray()['props']['materials'];
            });

        return collect($rows)->firstWhere('id', $material->id);
    }

    public function test_file_links_match_the_routes(): void
    {
        $pdf = $this->file('Lecture 1.pdf');
        $word = $this->file('Essay.docx');
        $old = $this->file('Old.pdf', ['download_token' => null]);

        $this->assertSame($pdf->downloadUrl(), $this->row($pdf)['download_url']);
        $this->assertSame($pdf->previewUrl(), $this->row($pdf)['preview_url']);
        $this->assertSame($word->downloadUrl(), $this->row($word)['download_url']);
        $this->assertNull($this->row($word)['preview_url']);
        $this->assertNull($this->row($old)['download_url']);
        $this->assertNull($this->row($old)['preview_url']);
    }

    public function test_only_the_owner_and_the_uploader_get_a_delete_link(): void
    {
        $mine = $this->file('Mine.pdf');
        $other = $this->file('Other.pdf');
        $noToken = $this->file('Old.pdf', ['manage_token' => null]);

        $this->assertNull($this->row($mine)['delete_url']);

        $this->withCookie('my_uploads', json_encode([$mine->manage_token]));
        $this->assertSame(
            route('material.destroy-mine', ['workspace' => $this->workspace->slug, 'slug' => $this->course->slug, 'material' => $mine->id]),
            $this->row($mine)['delete_url'],
        );
        $this->assertNull($this->row($other)['delete_url']);
        $this->assertNull($this->row($noToken)['delete_url']);

        $this->withSession([$this->workspace->ownerSessionKey() => $this->workspace->ownerSessionValue()]);
        $this->assertSame(route('material.destroy', ['material' => $other->id, 'token' => 'owner']), $this->row($other)['delete_url']);
    }

    public function test_ages_read_as_carbon_words_them(): void
    {
        // Ends of February and of a long month are where counting months goes wrong.
        foreach (['2026-12-26 11:30:00', '2028-02-29 00:00:00', '2027-03-01 09:00:00', '2027-03-31 23:59:59'] as $now) {
            Carbon::setTestNow($now);
            $ages = [44, 45, 59, 60, 3599, 3600];
            for ($day = 1; $day <= 800; $day++) {
                array_push($ages, $day * 86400 - 1, $day * 86400);
            }

            foreach ($ages as $seconds) {
                $at = now()->subSeconds($seconds);
                $this->assertSame(
                    $seconds < 45 ? 'just now' : $at->diffForHumans(short: true),
                    ShortAge::of($at, now()),
                    "{$at} seen at {$now}",
                );
            }
        }

        $this->assertSame('just now', ShortAge::of(now()->addMinute(), now()));
    }
}
