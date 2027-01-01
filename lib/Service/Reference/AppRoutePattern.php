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
     * Build a pattern from a template, or null when the template has no identifier.
     *
     * @param string $template The template, relative to the web root.
     *
     * @return array{regex: string, identifier: string, params: list<string>}|null
     *
     * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-a-declared-app-route-resolves-to-the-objects-card
     */
    public static function compile(string $template, bool $requireIdentifier=true): ?array
    {
        $template = rtrim(trim($template), '/');
        if (preg_match('#^/(?:index\.php/)?apps/#', $template) !== 1) {
            return null;
        }

        $template = preg_replace('#^/index\.php#', '', $template);
        $parts    = preg_split('/(\{[A-Za-z_][A-Za-z0-9_]*\}|:[A-Za-z_][A-Za-z0-9_]*)/', (string) $template, -1, PREG_SPLIT_DELIM_CAPTURE);

        $regex      = '';
        $params     = [];
        $identifier = null;
        foreach ((array) $parts as $index => $part) {
            if ($index % 2 === 0) {
                $regex .= preg_quote($part, '~');
                continue;
            }

            $name = trim($part, '{}:');
            if (in_array($name, $params, true) === true) {
                return null;
            }

            $params[] = $name;
            if ($identifier === null && in_array($name, self::IDENTIFIERS, true) === true) {
                $identifier = $name;
            }

            $regex .= '(?P<'.$name.'>[^/?&#]+)';
        }

        if ($identifier === null && $requireIdentifier === true) {
            return null;
        }

        return [
            'regex'      => '~^(?:/index\.php)?'.$regex.'/?$~',
            'identifier' => $identifier,
            'params'     => $params,
        ];
    }//end compile()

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
