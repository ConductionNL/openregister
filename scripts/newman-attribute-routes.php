<?php

/**
 * Routing attributes read from source, for scripts/newman-route-coverage.py
 * when vendor/ (and so OCP) is not installed.
 *
 * Same collection rules as lib/Service/Observability/AttributeRoutes.php:
 * files directly in lib/Controller/ named *Controller.php, in glob order,
 * methods in declaration order. The attribute arguments are constant
 * expressions, so they are evaluated as the arguments of a function with the
 * attribute's parameter names. An attribute that cannot be tied to the method
 * below it stops the run instead of being skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

/**
 * One route in routes.php shape.
 *
 * @return array<string, mixed>
 */
function newman_attribute_route(string $verb, string $url, ?array $requirements=null, ?array $defaults=null, ?string $root=null, ?string $postfix=null): array
{
    return array_filter(
        ['verb' => $verb, 'url' => $url, 'requirements' => $requirements, 'defaults' => $defaults, 'root' => $root, 'postfix' => $postfix],
        static fn ($value): bool => $value !== null
    );
}

/**
 * The attribute routes of lib/Controller, as ['routes' => [...], 'ocs' => [...]].
 *
 * @return array{routes: list<array<string, mixed>>, ocs: list<array<string, mixed>>}
 */
function newman_attribute_routes(string $repo): array
{
    $found = ['routes' => [], 'ocs' => []];
    foreach ((glob($repo.'/lib/Controller/*Controller.php') ?: []) as $file) {
        $source = (string) file_get_contents($file);
        $named  = preg_match_all('/#\[\s*\\\\?(?:[A-Za-z0-9_]+\\\\)*(?:FrontpageRoute|ApiRoute|Route)\s*\(/', $source);
        if ($named === 0) {
            continue;
        }

        $pattern = '/#\[\s*(FrontpageRoute|ApiRoute)\s*\((.*?)\)\]\s*(?:#\[[^\n]*\]\s*)*public\s+function\s+(\w+)\s*\(/s';
        $count   = preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
        if ($count !== $named) {
            fwrite(STDERR, basename($file).": $named routing attribute(s), $count read; cannot read this layout without vendor/\n");
            exit(2);
        }

        $controller = lcfirst(substr(basename($file, '.php'), 0, -10));
        foreach ($matches as [, $kind, $arguments, $method]) {
            $route         = eval('return newman_attribute_route('.$arguments.');');
            $route['name'] = $controller.'#'.$method;
            $found[$kind === 'ApiRoute' ? 'ocs' : 'routes'][] = $route;
        }
    }

    return $found;
}
