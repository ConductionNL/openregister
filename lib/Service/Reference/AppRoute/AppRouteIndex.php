<?php

/**
 * OpenRegister App Route Index
 *
 * The reversible routes of one app, read from the deepLinks and pages of
 * its manifest, and the matcher that turns a link back into an object or a
 * page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

/**
 * The compiled route index of one app.
 *
 * Reads the declarations an app already publishes forwards (design D2):
 * `deepLinks[].urlTemplate`, `pages[]` of type `detail` and other pages with
 * a route, and compiles each into one anchored pattern. It reads no database
 * and stores slugs, never ids, so the compiled index can live in the
 * distributed cache keyed by app version and manifest hash.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRouteIndex {

	/**
	 * Constructor.
	 *
	 * @param string                    $appId  The app the routes belong to.
	 * @param array<int, AppRoute>       $routes The routes, deep links first.
	 * @param AppPickerDeclaration|null  $picker The app's own Smart Picker entry, or null when it asks for none.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $routes,
		public readonly ?AppPickerDeclaration $picker=null,
	) {
	}//end __construct()

	/**
	 * Compile the route index of one app from its manifest.
	 *
	 * Use AppRouteCompiler directly to log the skipped templates and duplicates.
	 *
	 * @param string               $appId    The app id.
	 * @param array<string, mixed> $manifest The decoded src/manifest.json.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public static function fromManifest(string $appId, array $manifest): self {
		return (new AppRouteCompiler(appId: $appId))->compile(manifest: $manifest);
	}//end fromManifest()

	/**
	 * Match a link's path against the routes.
	 *
	 * @param string $path The link below the web root, with query and fragment
	 *                     (`/index.php/apps/decidiq/#/meetings/<uuid>`).
	 *
	 * @return AppRouteMatch|null The first matching route, or null.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function match(string $path): ?AppRouteMatch {
		if (self::appIdOf(path: $path) !== $this->appId) {
			return null;
		}

		foreach ($this->routes as $route) {
			if (preg_match($route->pattern, $path, $matches) === 1) {
				return self::matchOf(route: $route, matches: $matches);
			}
		}

		return null;
	}//end match()

	/**
	 * The match of one route, its placeholders decoded.
	 *
	 * @param AppRoute            $route   The route that matched.
	 * @param array<int, string> $matches The capture groups of the match.
	 *
	 * @return AppRouteMatch
	 */
	private static function matchOf(AppRoute $route, array $matches): AppRouteMatch {
		$values = [];
		foreach ($route->params as $position => $name) {
			$values[$name] = rawurldecode($matches[($position + 1)]);
		}

		return new AppRouteMatch(
			route: $route,
			identifier: $values[$route->identifier ?? ''] ?? null,
			registerSlug: $route->registerSlug ?? ($values['register'] ?? null),
			schemaSlug: $route->schemaSlug ?? ($values['schema'] ?? null),
		);
	}//end matchOf()

	/**
	 * The app id a path names in its `/apps/<id>` segment, or null.
	 *
	 * This is the one string comparison a foreign URL costs (design D3).
	 *
	 * @param string $path The link below the web root.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public static function appIdOf(string $path): ?string {
		if (preg_match('#^(?:/index\.php)?/apps/([a-z0-9_]+)(?:[/?\#]|$)#', $path, $matches) !== 1) {
			return null;
		}

		return $matches[1];
	}//end appIdOf()

	/**
	 * The index as a plain array, for the distributed cache.
	 *
	 * @return array{appId: string, routes: array<int, array<string, mixed>>, picker: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function toArray(): array {
		return [
			'appId' => $this->appId,
			'routes' => array_map(static fn (AppRoute $route): array => $route->toArray(), $this->routes),
			'picker' => $this->picker?->toArray(),
		];
	}//end toArray()

	/**
	 * An index read back from its cached array.
	 *
	 * @param array<string, mixed> $data The array toArray() wrote.
	 *
	 * @return self
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppRoute::fromArray() is the named constructor of the cached value object; there is no instance to inject.
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public static function fromArray(array $data): self {
		return new self(
			appId: (string)$data['appId'],
			routes: array_map(static fn (array $route): AppRoute => AppRoute::fromArray($route), array_values((array)$data['routes'])),
			picker: self::pickerFromArray(data: $data['picker'] ?? null),
		);
	}//end fromArray()

	/**
	 * The cached picker declaration, or null when the app asks for none.
	 *
	 * @param mixed $data The cached `picker` value.
	 *
	 * @return AppPickerDeclaration|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromArray() is the named constructor of the cached value object.
	 */
	private static function pickerFromArray(mixed $data): ?AppPickerDeclaration {
		if (is_array($data) === false) {
			return null;
		}

		return AppPickerDeclaration::fromArray(data: $data);
	}//end pickerFromArray()
}//end class
