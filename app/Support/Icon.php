<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Kubai line icons (MIT, resources/icons/LICENSE). The Vue pages draw from the
 * same file through Icon.vue, so keep the two in step.
 */
class Icon
{
    /** Kubai draws at 2; a touch more holds its own beside semibold text at 16px. */
    public const STROKE = 2.25;

    /** @var array<string, string>|null */
    private static ?array $icons = null;

    /** Always decorative: the text or label beside it says what it means. */
    public static function svg(string $name, string $class = '', float $stroke = self::STROKE): string
    {
        self::$icons ??= json_decode(file_get_contents(resource_path('icons/kubai.json')), true, flags: JSON_THROW_ON_ERROR);

        $body = self::$icons[$name] ?? throw new InvalidArgumentException("No icon called [{$name}].");

        return '<svg aria-hidden="true" class="'.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round">'.$body.'</svg>';
    }
}
