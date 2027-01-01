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

use OCA\OpenRegister\Service\Reference\AppRoutePattern;
use Psr\Log\LoggerInterface;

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
	 * Placeholder names that name the object, in order of preference.
	 */
	private const IDENTIFIERS = ['uuid', 'id'];


	/**
	 * Constructor.
	 *
	 * @param string              $appId  The app the routes belong to.
	 * @param array<int, AppRoute> $routes The routes, deep links first.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $routes,
	) {
	}//end __construct()

	/**
	 * Compile the route index of one app from its manifest.
	 *
	 * @param string               $appId    The app id.
	 * @param array<string, mixed> $manifest The decoded src/manifest.json.
	 * @param LoggerInterface|null $logger   Receives one debug line per skipped template and duplicate.
	 *
	 * @return self
	 */
	public static function fromManifest(string $appId, array $manifest, ?LoggerInterface $logger=null): self {
		$routes = [];
		foreach (self::entries(value: $manifest['deepLinks'] ?? null) as $deepLink) {
			$route = self::deepLinkRoute(appId: $appId, deepLink: $deepLink, logger: $logger);
			if ($route !== null) {
				$routes[] = $route;
			}
		}

		foreach (self::entries(value: $manifest['pages'] ?? null) as $page) {
			foreach (self::pageRoutes(appId: $appId, page: $page) as $route) {
				$routes[] = $route;
			}
		}

		return new self(appId: $appId, routes: self::withoutDuplicates(appId: $appId, routes: $routes, logger: $logger));
	}//end fromManifest()

	/**
	 * Match a link's path against the routes.
	 *
	 * @param string $path The link below the web root, with query and fragment
	 *                     (`/index.php/apps/decidiq/#/meetings/<uuid>`).
	 *
	 * @return AppRouteMatch|null The first matching route, or null.
	 */
	public function match(string $path): ?AppRouteMatch {
		if (self::appIdOf(path: $path) !== $this->appId) {
			return null;
		}

		foreach ($this->routes as $route) {
			if (preg_match($route->pattern, $path, $matches) !== 1) {
				continue;
			}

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
		}

		return null;
	}//end match()

	/**
	 * The app id a path names in its `/apps/<id>` segment, or null.
	 *
	 * This is the one string comparison a foreign URL costs (design D3).
	 *
	 * @param string $path The link below the web root.
	 *
	 * @return string|null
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
	 * @return array{appId: string, routes: array<int, array<string, mixed>>}
	 */
	public function toArray(): array {
		return [
			'appId' => $this->appId,
			'routes' => array_map(static fn (AppRoute $route): array => $route->toArray(), $this->routes),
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
	 */
	public static function fromArray(array $data): self {
		return new self(
			appId: (string)$data['appId'],
			routes: array_map(static fn (array $route): AppRoute => AppRoute::fromArray($route), array_values((array)$data['routes'])),
		);
	}//end fromArray()

	/**
	 * The object route of one deepLinks entry, or null when it is not reversible.
	 *
	 * @param string               $appId    The app id.
	 * @param array<string, mixed> $deepLink One deepLinks entry.
	 * @param LoggerInterface|null $logger   Receives the skip line.
	 *
	 * @return AppRoute|null
	 */
	private static function deepLinkRoute(string $appId, array $deepLink, ?LoggerInterface $logger): ?AppRoute {
		$template = $deepLink['urlTemplate'] ?? null;
		$register = $deepLink['registerSlug'] ?? null;
		$schema   = $deepLink['schemaSlug'] ?? null;
		if (is_string($template) === false || is_string($register) === false || is_string($schema) === false) {
			return null;
		}

		[$pattern, $params] = self::compile(path: $template);
		$identifier         = self::identifierOf(params: $params);
		if ($identifier === null || self::appIdOf(path: $template) !== $appId) {
			$logger?->debug(
				message: '[AppRouteIndex] Skipped a deep link of {app} that names no object of its own app: {template}',
				context: ['app' => $appId, 'template' => $template]
			);
			return null;
		}

		return new AppRoute(
			appId: $appId,
			kind: AppRoute::KIND_OBJECT,
			source: AppRoute::SOURCE_DEEP_LINK,
			pattern: $pattern,
			params: $params,
			identifier: $identifier,
			registerSlug: $register,
			schemaSlug: $schema,
		);
	}//end deepLinkRoute()

	/**
	 * The routes of one manifest page: a detail page in history and hash form,
	 * or a page card for a page without parameters.
	 *
	 * @param string               $appId The app id.
	 * @param array<string, mixed> $page  One pages entry.
	 *
	 * @return array<int, AppRoute>
	 */
	private static function pageRoutes(string $appId, array $page): array {
		$route = $page['route'] ?? null;
		if (is_string($route) === false || str_starts_with($route, '/') === false) {
			return [];
		}

		$routes = [];
		foreach (['/apps/'.$appId, '/apps/'.$appId.'/#'] as $prefix) {
			[$pattern, $params] = self::compile(path: $prefix.$route);
			$built = self::pageRoute(appId: $appId, page: $page, pattern: $pattern, params: $params);
			if ($built !== null) {
				$routes[] = $built;
			}
		}

		return $routes;
	}//end pageRoutes()

	/**
	 * One compiled page route, or null when the page cannot be reversed.
	 *
	 * @param string               $appId   The app id.
	 * @param array<string, mixed> $page    The pages entry.
	 * @param string               $pattern The compiled pattern.
	 * @param array<int, string>   $params  Its placeholder names.
	 *
	 * @return AppRoute|null
	 */
	private static function pageRoute(string $appId, array $page, string $pattern, array $params): ?AppRoute {
		$pageId = null;
		if (isset($page['id']) === true) {
			$pageId = (string)$page['id'];
		}

		if ($params === []) {
			return new AppRoute(
				appId: $appId,
				kind: AppRoute::KIND_PAGE,
				source: AppRoute::SOURCE_PAGE,
				pattern: $pattern,
				params: [],
				pageId: $pageId,
				title: self::text(value: $page['title'] ?? null),
				icon: self::text(value: $page['icon'] ?? null),
			);
		}

		if (($page['type'] ?? null) !== 'detail' || self::identifierOf(params: $params) === null) {
			return null;
		}

		return self::detailRoute(appId: $appId, config: $page['config'] ?? null, compiled: [$pattern, $params], pageId: $pageId);
	}//end pageRoute()

	/**
	 * The object route of a detail page, or null when its register or schema is bound by neither config nor path.
	 *
	 * @param string                                   $appId    The app id.
	 * @param mixed                                    $config   The page's config.
	 * @param array{0: string, 1: array<int, string>} $compiled The compiled pattern and its placeholder names.
	 * @param string|null                              $pageId   The manifest page id.
	 *
	 * @return AppRoute|null
	 */
	private static function detailRoute(string $appId, mixed $config, array $compiled, ?string $pageId): ?AppRoute {
		[$pattern, $params] = $compiled;
		if (is_array($config) === false) {
			$config = [];
		}

		$register = self::literalSlug(value: $config['register'] ?? null, param: 'register', params: $params);
		$schema   = self::literalSlug(value: $config['schema'] ?? null, param: 'schema', params: $params);
		if ($register === false || $schema === false) {
			return null;
		}

		return new AppRoute(
			appId: $appId,
			kind: AppRoute::KIND_OBJECT,
			source: AppRoute::SOURCE_DETAIL,
			pattern: $pattern,
			params: $params,
			identifier: self::identifierOf(params: $params),
			registerSlug: $register,
			schemaSlug: $schema,
			pageId: $pageId,
		);
	}//end detailRoute()

	/**
	 * A non-empty string from the manifest, or null.
	 *
	 * @param mixed $value The manifest value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end text()

	/**
	 * A literal slug from a page's config, null when the path binds it, false when neither does.
	 *
	 * @param mixed              $value  The config value.
	 * @param string             $param  The path parameter that may bind it instead.
	 * @param array<int, string> $params The route's parameters.
	 *
	 * @return string|null|false
	 */
	private static function literalSlug(mixed $value, string $param, array $params): string|null|false {
		if (in_array($param, $params, true) === true) {
			return null;
		}

		if (is_string($value) === true && preg_match('/^[A-Za-z0-9_-]+$/', $value) === 1) {
			return $value;
		}

		return false;
	}//end literalSlug()

	/**
	 * Compile a path template through the shared AppRoutePattern compiler.
	 *
	 * @param string $path The template, `{name}` or `:name` placeholders.
	 *
	 * @return array{0: string, 1: array<int, string>} The pattern and the placeholder names;
	 *                                                 a pattern that never matches when the template is invalid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppRoutePattern is a stateless compiler shared with the object shapes; there is no instance to inject.
	 */
	private static function compile(string $path): array {
		$compiled = AppRoutePattern::compileAny(template: $path);
		if ($compiled === null) {
			return ['~(?!)~', []];
		}

		return [$compiled['regex'], $compiled['params']];
	}//end compile()

	/**
	 * The placeholder that names the object, or null.
	 *
	 * @param array<int, string> $params The placeholder names.
	 *
	 * @return string|null
	 */
	private static function identifierOf(array $params): ?string {
		foreach (self::IDENTIFIERS as $name) {
			if (in_array($name, $params, true) === true) {
				return $name;
			}
		}

		return null;
	}//end identifierOf()

	/**
	 * Keep the first route per pattern, placeholder names aside; deep links come first, so they win.
	 *
	 * @param string               $appId  The app id.
	 * @param array<int, AppRoute> $routes The routes in declaration order.
	 * @param LoggerInterface|null $logger Receives one line per dropped duplicate.
	 *
	 * @return array<int, AppRoute>
	 */
	private static function withoutDuplicates(string $appId, array $routes, ?LoggerInterface $logger): array {
		$kept = [];
		foreach ($routes as $route) {
			$key = (string)preg_replace('/\(\?P<[^>]+>/', '(', $route->pattern);
			if (isset($kept[$key]) === true) {
				$logger?->debug(
					message: '[AppRouteIndex] {app} declares {pattern} twice; the {winner} declaration wins',
					context: ['app' => $appId, 'pattern' => $route->pattern, 'winner' => $kept[$key]->source]
				);
				continue;
			}

			$kept[$key] = $route;
		}

		return array_values($kept);
	}//end withoutDuplicates()

	/**
	 * The array entries of a manifest list, or none.
	 *
	 * @param mixed $value The manifest value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function entries(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end list()
}//end class
