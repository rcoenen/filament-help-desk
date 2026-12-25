<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk;

/**
 * Resolves Filament resources, pages and widgets from configuration:
 *   - an absent key keeps its default,
 *   - null or false disables the entry (or whole group) so it is omitted,
 *   - a class-string replaces the default.
 */
final class ConfiguredComponents
{
    /**
     * Resolve a single configured class key.
     *
     * @param  class-string|null  $default
     * @return class-string|null
     */
    public static function one(string $key, ?string $default = null): ?string
    {
        return self::normalizeClass(config($key, $default));
    }

    /**
     * Resolve one named entry inside a keyed group (e.g. `admin.resources`).
     *
     * @param  class-string|null  $default
     * @return class-string|null
     */
    public static function entry(string $groupKey, string $name, ?string $default = null): ?string
    {
        $group = config($groupKey, []);

        if (! is_array($group)) {
            return null;
        }

        $value = array_key_exists($name, $group) ? $group[$name] : $default;

        return self::normalizeClass($value);
    }

    /**
     * Resolve a keyed group of config entries mapped to default classes.
     *
     * Setting the group key itself to null or false disables every entry in it.
     * Setting an individual entry to null or false disables only that entry.
     *
     * @param  array<string, class-string>  $defaults
     * @return list<class-string>
     */
    public static function group(string $groupKey, array $defaults): array
    {
        $group = config($groupKey, $defaults);

        if (! is_array($group)) {
            return [];
        }

        $resolved = [];

        foreach ($defaults as $name => $default) {
            $value = array_key_exists($name, $group) ? $group[$name] : $default;
            $class = self::normalizeClass($value);

            if ($class !== null) {
                $resolved[] = $class;
            }
        }

        return $resolved;
    }

    /**
     * Resolve a configured list (or map) of classes such as widgets.
     *
     * Setting the key itself to null or false registers none. Entries set to
     * null or false are omitted.
     *
     * @param  array<int|string, mixed>  $default
     * @return list<mixed>
     */
    public static function list(string $key, array $default = []): array
    {
        $values = config($key, $default);

        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(
            $values,
            static fn (mixed $value): bool => $value !== null && $value !== false && $value !== '',
        ));
    }

    /**
     * @return class-string|null
     */
    private static function normalizeClass(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        /** @var class-string $value */
        return $value;
    }
}
