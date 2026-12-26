<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageScriptsTest extends TestCase
{
    use RefreshDatabase;

    private string $hotFile;

    protected function setUp(): void
    {
        parent::setUp();

        // Without a secret /operator is a 404, as on CI, which has no .env.
        config(['noteshare.operator_secret' => 'test-secret']);

        // A dev-server file makes @vite print its tags without a build.
        $this->hotFile = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($this->hotFile, 'http://vite.test');
        $this->withVite();
        $this->app->instance(Vite::class, (new Vite)->useHotFile($this->hotFile));
    }

    protected function tearDown(): void
    {
        @unlink($this->hotFile);

        parent::tearDown();
    }

    #[DataProvider('bladePages')]
    public function test_a_blade_page_never_loads_vue(string $path): void
    {
        $this->get($path)->assertOk()
            ->assertSee('resources/js/blade.js', false)
            ->assertDontSee('resources/js/app.js', false);
    }

    public static function bladePages(): array
    {
        return array_map(fn ($path) => [$path], ['/', '/about', '/lecturers', '/schools', '/privacy', '/terms', '/operator']);
    }

    public function test_an_inertia_page_loads_the_app(): void
    {
        $this->get('/start')->assertOk()->assertSee('resources/js/app.js', false);
    }

    /** One import here would send Vue to every Blade page again, and nothing would look wrong. */
    public function test_the_blade_script_imports_nothing(): void
    {
        $this->assertDoesNotMatchRegularExpression('/^\s*import\b|\bimport\s*\(|\bfrom\s+[\'"]/m', file_get_contents(resource_path('js/blade.js')));
    }
}
