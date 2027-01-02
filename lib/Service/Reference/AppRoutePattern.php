<?php

/**
 * One app route template compiled to an anchored pattern.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

/**
 * Compiles a deep-link template or a detail route into one anchored regular
 * expression and reads the object identifier and the path parameters back
 * out of a URL path.
 *
 * Placeholders are `{name}` or `:name`. The identifier is `uuid` or `id`; a
 * template without one is not reversible and does not compile. Every other
 * placeholder matches one path segment or one query value. A hash-routed
 * template (`/apps/x/#/meetings/{uuid}`) keeps its `#`, and both forms accept
 * an optional `/index.php` in front.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRoutePattern
{
    /**
     * The placeholder names that name the object.
     */
    public const IDENTIFIERS = ['uuid', 'id'];

    /**
     * The longest placeholder name PCRE accepts as a named group.
     */
    private const MAX_NAME_LENGTH = 32;

    /**
     * Build a pattern from a template, or null when the template has no identifier.
     *
     * @param string $template The template, relative to the web root.
     *
     * @return array{regex: string, identifier: string, params: list<string>}|null
     *
     * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-a-declared-app-route-resolves-to-the-objects-card
     */
    public static function compile(string $template): ?array
    {
        $compiled = self::compileAny(template: $template);
        if ($compiled === null || $compiled['identifier'] === null) {
            return null;
        }

        return $compiled;
    }//end compile()

    /**
     * Build a pattern from a template with or without an identifier, such as a list page's route.
     *
     * @param string $template The template, relative to the web root.
     *
     * @return array{regex: string, identifier: string|null, params: list<string>}|null Null when the template is not below
     *                                                                           /apps/, repeats a placeholder or has one
     *                                                                           longer than 32 characters.
     *
     * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-a-declared-app-route-resolves-to-the-objects-card
     */
    public static function compileAny(string $template): ?array
    {
        $template = rtrim(trim($template), '/');
        if (preg_match('#^/(?:index\.php/)?apps/#', $template) !== 1) {
            return null;
        }

        $template = (string) preg_replace('#^/index\.php#', '', $template);
        $parts    = preg_split('/(\{[A-Za-z_][A-Za-z0-9_]*\}|:[A-Za-z_][A-Za-z0-9_]*)/', $template, -1, PREG_SPLIT_DELIM_CAPTURE);

        return self::fromParts(parts: (array) $parts);
    }//end compileAny()

    /**
     * The pattern of a template split into literal text and placeholders, or null when a placeholder repeats
     * or is longer than PCRE allows for a named group.
     *
     * @param array<int, string> $parts Literal text at even indexes, placeholders at odd ones.
     *
     * @return array{regex: string, identifier: string|null, params: list<string>}|null
     */
    private static function fromParts(array $parts): ?array
    {
        $params = self::paramsOf(parts: $parts);
        if ($params === null || max([0, ...array_map('strlen', $params)]) > self::MAX_NAME_LENGTH) {
            return null;
        }

        return [
            'regex'      => '~^(?:/index\.php)?'.self::regexOf(parts: $parts).'/?$~',
            'identifier' => self::identifierOf(params: $params),
            'params'     => $params,
        ];
    }//end fromParts()

    /**
     * The placeholder names of a split template, in order, or null when one repeats.
     *
     * @param array<int, string> $parts Literal text at even indexes, placeholders at odd ones.
     *
     * @return list<string>|null
     */
    private static function paramsOf(array $parts): ?array
    {
        $params = [];
        foreach ($parts as $index => $part) {
            $name = trim($part, '{}:');
            if ($index % 2 === 1 && in_array($name, $params, true) === true) {
                return null;
            }

            if ($index % 2 === 1) {
                $params[] = $name;
            }
        }

        return $params;
    }//end paramsOf()

    /**
     * The regex body of a split template: literal text quoted, each placeholder a named group.
     *
     * @param array<int, string> $parts Literal text at even indexes, placeholders at odd ones.
     *
     * @return string
     */
    private static function regexOf(array $parts): string
    {
        $regex = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $regex .= preg_quote($part, '~');
                continue;
            }

            $regex .= '(?P<'.trim($part, '{}:').'>[^/?&#]+)';
        }

        return $regex;
    }//end regexOf()

    /**
     * The first placeholder that names the object, or null.
     *
     * @param list<string> $params The placeholder names, in template order.
     *
     * @return string|null
     */
    private static function identifierOf(array $params): ?string
    {
        foreach ($params as $name) {
            if (in_array($name, self::IDENTIFIERS, true) === true) {
                return $name;
            }
        }

        return null;
    }//end identifierOf()

    /**
     * Match a URL path (with its query and fragment) against a compiled pattern.
     *
     * @param array{regex: string, identifier: string, params: list<string>} $pattern The compiled pattern.
     * @param string                                                         $path    The path after the host.
     *
     * @return array<string, string>|null The placeholder values, or null when it does not match.
     *
     * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-a-declared-app-route-resolves-to-the-objects-card
     */
    public static function match(array $pattern, string $path): ?array
    {
        if (preg_match($pattern['regex'], $path, $matches) !== 1) {
            return null;
        }

        $values = [];
        foreach ($pattern['params'] as $name) {
            $values[$name] = rawurldecode($matches[$name]);
        }

        return $values;
    }//end match()
}//end class
