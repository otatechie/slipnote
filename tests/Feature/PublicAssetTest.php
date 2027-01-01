<?php

namespace Tests\Feature;

use App\Support\PublicAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Icons keep their names and are cached for a year, so their links carry a
 * hash of the file: a new logo has to reach people who have visited before.
 */
class PublicAssetTest extends TestCase
{
    use RefreshDatabase;

    private function versioned(string $path): string
    {
        return $path.'?v='.substr(hash_file('xxh3', public_path($path)), 0, 8);
    }

    public function test_a_link_carries_a_hash_of_the_file(): void
    {
        $this->assertSame($this->versioned('/logo-mark.png'), PublicAsset::url('/logo-mark.png'));
        $this->assertMatchesRegularExpression('#^/og\.png\?v=[0-9a-f]{8}$#', PublicAsset::url('/og.png'));
    }

    public function test_a_missing_file_keeps_its_plain_link(): void
    {
        $this->assertSame('/no-such-icon.png', PublicAsset::url('/no-such-icon.png'));
    }

    public function test_pages_link_the_versioned_icons(): void
    {
        foreach (['/', '/privacy', '/schools'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('href="'.$this->versioned('/favicon.ico').'"', false)
                ->assertSee('href="'.$this->versioned('/apple-touch-icon.png').'"', false)
                ->assertSee('src="'.$this->versioned('/logo-mark.png').'"', false)
                ->assertDontSee('src="/logo-mark.png"', false);
        }
    }

    public function test_the_app_screens_and_the_install_manifest_use_them_too(): void
    {
        $this->get('/start')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('logoUrl', $this->versioned('/logo-mark.png')));

        $icons = $this->get('/manifest.webmanifest')->assertOk()->json('icons');
        $this->assertSame($this->versioned('/icon-512-maskable.png'), $icons[2]['src']);
        $this->assertSame('maskable', $icons[2]['purpose']);
    }
}
