<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\InteractsWithWorkspace;
use Tests\TestCase;

/**
 * An uploader can delete their own file after leaving the page, from the same
 * browser: its manage_token rides in an encrypted cookie, never in the page.
 */
class UploaderDeleteTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Storage::fake('local');
        $this->course = Course::create(['code' => 'BIO 9', 'title' => 'Biology', 'slug' => 'bio-9']);
    }

    private function upload(string $name = 'cells.pdf'): Material
    {
        // Content differs by name: identical files would be refused as duplicates.
        $this->post(route('course.upload', $this->wsParams(['slug' => 'bio-9'])), [
            'section' => 'notes',
            'files' => [UploadedFile::fake()->createWithContent($name, "content of {$name}")],
        ])->assertRedirect();

        return Material::latest('id')->firstOrFail();
    }

    private function mineUrl(Material $material, ?Workspace $workspace = null, string $slug = 'bio-9'): string
    {
        return route('material.destroy-mine', [
            'workspace' => ($workspace ?? $this->workspace)->slug,
            'slug' => $slug,
            'material' => $material->id,
        ]);
    }

    private function deleteUrlOnPage(Material $material): ?string
    {
        $this->flushSession();
        $props = $this->get(route('course.show', $this->wsParams(['slug' => 'bio-9'])))
            ->assertOk()
            ->viewData('page')['props'];

        return collect($props['materials'])->firstWhere('id', $material->id)['delete_url'] ?? null;
    }

    public function test_an_upload_remembers_the_file_in_an_encrypted_cookie(): void
    {
        $response = $this->post(route('course.upload', $this->wsParams(['slug' => 'bio-9'])), [
            'section' => 'notes',
            'files' => [UploadedFile::fake()->create('cells.pdf', 50, 'application/pdf')],
        ]);

        $material = Material::firstOrFail();
        $response->assertCookie('my_uploads', json_encode([$material->manage_token]));
    }

    public function test_the_uploader_can_delete_their_file_later_from_the_same_browser(): void
    {
        $material = $this->upload();

        // A later visit: the page offers Delete, by a URL that carries no token.
        $this->withCookie('my_uploads', json_encode([$material->manage_token]));
        $url = $this->deleteUrlOnPage($material);
        $this->assertSame($this->mineUrl($material), $url);
        $this->assertStringNotContainsString($material->manage_token, $url);

        $this->delete($url)->assertRedirect()->assertCookie('my_uploads', json_encode([]));

        $this->assertNull(Material::find($material->id));
        Storage::disk('local')->assertMissing($material->stored_path);
    }

    public function test_another_browser_gets_no_delete_and_is_refused(): void
    {
        $material = $this->upload();

        // The test client keeps no response cookies: this request is another browser.
        $this->assertNull($this->deleteUrlOnPage($material));

        $this->delete($this->mineUrl($material))->assertForbidden();
        $this->assertNotNull(Material::find($material->id));
    }

    public function test_a_cookie_for_another_file_does_not_delete_this_one(): void
    {
        $mine = $this->upload('mine.pdf');
        $theirs = $this->upload('theirs.pdf');
        $this->assertNotSame($mine->id, $theirs->id);

        $this->withCookie('my_uploads', json_encode([$mine->manage_token]));

        $this->delete($this->mineUrl($theirs))->assertForbidden();
        $this->assertNotNull(Material::find($theirs->id));
    }

    public function test_a_file_on_another_board_cannot_be_deleted_through_this_one(): void
    {
        [$other] = Workspace::provision('Other class');
        $this->actingInWorkspace($other);
        Course::create(['code' => 'BIO 9', 'title' => 'Biology', 'slug' => 'bio-9']);
        $this->actingInWorkspace($this->workspace);

        $material = $this->upload();
        $this->withCookie('my_uploads', json_encode([$material->manage_token]));

        // The file belongs to this board: under the other board's address it does not exist.
        $this->delete($this->mineUrl($material, $other))->assertNotFound();
        $this->assertNotNull(Material::find($material->id));
    }

    public function test_owner_mode_uploads_are_not_remembered(): void
    {
        $this->unlockOwnerSession();

        $this->post(route('course.upload', $this->wsParams(['slug' => 'bio-9'])), [
            'section' => 'notes',
            'files' => [UploadedFile::fake()->create('cells.pdf', 50, 'application/pdf')],
        ])->assertCookieMissing('my_uploads');
    }
}
