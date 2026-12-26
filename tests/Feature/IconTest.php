<?php

namespace Tests\Feature;

use App\Support\Icon;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class IconTest extends TestCase
{
    /** A misspelt name in a Vue page draws an empty box and says nothing. */
    public function test_every_icon_the_pages_ask_for_exists_and_none_is_left_over(): void
    {
        $known = array_keys(json_decode(file_get_contents(resource_path('icons/kubai.json')), true));
        $used = [];

        foreach (Finder::create()->files()->in(resource_path())->name(['*.vue', '*.blade.php']) as $file) {
            preg_match_all('/<(?:Icon|x-icon) name="([^"]+)"|Icon::svg\(\'([^\']+)\'/', $file->getContents(), $found);
            $used = [...$used, ...array_filter([...$found[1], ...$found[2]])];
        }

        $this->assertNotEmpty($used);
        $this->assertEqualsCanonicalizing(array_values(array_unique($used)), $known);
    }

    public function test_an_unknown_icon_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Icon::svg('no-such-icon');
    }

    public function test_an_icon_is_hidden_from_screen_readers_and_takes_a_class(): void
    {
        $this->blade('<x-icon name="check" class="size-4 text-teal" />')
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('class="size-4 text-teal"', false);
    }
}
