<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\Factory;

/**
 * Runs what an extension adds to a storefront page, so that its failure
 * stays its own.
 *
 * Catching the exception is not enough. A view that fails clears the state
 * of the view factory it shares with the page being drawn (open components,
 * sections, pushed styles), and the page breaks after it. The state is kept
 * before the extension runs and put back when it fails. When it succeeds
 * nothing is touched, so styles and scripts it pushed reach the page.
 */
final class ExtensionFragment
{
    /** What a failing view clears, or may leave half open. */
    private const STATE = [
        'renderCount', 'renderedOnce',
        'sections', 'sectionStack',
        'pushes', 'prepends', 'pushStack',
        'componentStack', 'componentData', 'currentComponentData', 'slots', 'slotStack',
        'fragments', 'fragmentStack',
        'loopsStack',
    ];

    /** What the callable answers, or null when it throws, which is reported. */
    public static function guard(callable $fn): mixed
    {
        $factory = app('view');
        $state = $factory instanceof Factory ? self::state($factory) : null;

        try {
            return $fn();
        } catch (\Throwable $e) {
            if ($state !== null) {
                self::restore($factory, $state);
            }
            report($e);

            return null;
        }
    }

    /**
     * A fragment as markup: an Htmlable as it draws itself, a plain string
     * escaped, anything else (or an Htmlable that fails to draw) nothing.
     */
    public static function html(mixed $fragment): string
    {
        return match (true) {
            $fragment instanceof Htmlable => trim((string) self::guard(fn () => $fragment->toHtml())),
            is_string($fragment) => e(trim($fragment)),
            default => '',
        };
    }

    /** @return array<string, mixed> */
    private static function state(Factory $factory): array
    {
        $names = array_flip(self::STATE);

        return (fn (): array => array_intersect_key(get_object_vars($this), $names))->call($factory);
    }

    /** @param  array<string, mixed>  $state */
    private static function restore(Factory $factory, array $state): void
    {
        (function () use ($state): void {
            foreach ($state as $name => $value) {
                $this->{$name} = $value;
            }
        })->call($factory);
    }
}
