<?php

/**
 * OpenRegister App Route Compiler
 *
 * Compiles the deepLinks and pages of one app's manifest into its route index.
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
 * Compiles one app's manifest into an AppRouteIndex.
 *
 * Reads the declarations an app already publishes forwards (design D2):
 * `deepLinks[].urlTemplate`, `pages[]` of type `detail` and other pages with
 * a route, and compiles each into one anchored pattern. Deep links come first,
 * so they win over a detail page that produces the same pattern.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRouteCompiler {

	/**
	 * Constructor.
	 *
	 * @param string               $appId  The app whose manifest is compiled.
	 * @param LoggerInterface|null $logger Receives one debug line per skipped template and duplicate.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * Compile the route index of the app from its manifest.
	 *
	 * @param array<string, mixed> $manifest The decoded src/manifest.json.
	 *
	 * @return AppRouteIndex
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function compile(array $manifest): AppRouteIndex {
		$routes = [];
		foreach (self::entries(value: $manifest['deepLinks'] ?? null) as $deepLink) {
			$routes[] = $this->deepLinkRoute(deepLink: $deepLink);
		}

		$references = $manifest['references'] ?? null;
		if (is_array($references) === false) {
			$references = [];
		}

		foreach (self::entries(value: $manifest['pages'] ?? null) as $page) {
			array_push($routes, ...$this->pageRoutes(page: $page, withCard: self::pageCardAllowed(page: $page, references: $references)));
		}

		$routes = array_values(array_filter($routes));
		return new AppRouteIndex(appId: $this->appId, routes: self::staticFirst(routes: $this->withoutDuplicates(routes: $routes)));
	}//end compile()

	/**
	 * The routes with fewer placeholders first, manifest order kept among equals.
	 *
	 * The index returns its first match, so `/cases/new` must come before `/cases/:id`, as vue-router ranks them.
	 *
	 * @param array<int, AppRoute> $routes The routes in manifest order.
	 *
	 * @return array<int, AppRoute>
	 */
	private static function staticFirst(array $routes): array {
		usort($routes, static fn (AppRoute $a, AppRoute $b): int => count($a->params) <=> count($b->params));

		return $routes;
	}//end staticFirst()

	/**
	 * The object route of one deepLinks entry, or null when it is not reversible.
	 *
	 * @param array<string, mixed> $deepLink One deepLinks entry.
	 *
	 * @return AppRoute|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppRouteIndex::appIdOf() is a pure parser of the path; there is no instance to inject.
	 */
	private function deepLinkRoute(array $deepLink): ?AppRoute {
		$template = $deepLink['urlTemplate'] ?? null;
		if (self::allStrings(values: [$template, $deepLink['registerSlug'] ?? null, $deepLink['schemaSlug'] ?? null]) === false) {
			return null;
		}

		[$pattern, $params] = self::compilePath(path: $template);
		$identifier         = self::identifierOf(params: $params);
		if ($identifier === null || AppRouteIndex::appIdOf(path: $template) !== $this->appId) {
			return $this->skipped(template: $template);
		}

		$binding = ['source' => AppRoute::SOURCE_DEEP_LINK, 'register' => (string)$deepLink['registerSlug'], 'schema' => (string)$deepLink['schemaSlug']];
		return $this->objectRoute(compiled: [$pattern, $params], binding: $binding);
	}//end deepLinkRoute()

	/**
	 * The routes of one manifest page: a detail page in history and hash form,
	 * or a page card for a page without parameters.
	 *
	 * @param array<string, mixed> $page     One pages entry.
	 * @param bool                 $withCard Whether a page without parameters gets a page card.
	 *
	 * @return array<int, AppRoute>
	 */
	private function pageRoutes(array $page, bool $withCard): array {
		$route = $page['route'] ?? null;
		if (is_string($route) === false || str_starts_with($route, '/') === false) {
			return [];
		}

		$routes = [];
		foreach (['/apps/'.$this->appId, '/apps/'.$this->appId.'/#'] as $prefix) {
			$routes[] = $this->pageRoute(page: $page, compiled: self::compilePath(path: $prefix.$route), withCard: $withCard);
		}

		return array_values(array_filter($routes));
	}//end pageRoutes()

	/**
	 * One compiled page route, or null when the page cannot be reversed.
	 *
	 * @param array<string, mixed>                    $page     The pages entry.
	 * @param array{0: string, 1: array<int, string>} $compiled The compiled pattern and its placeholder names.
	 * @param bool                                    $withCard Whether a page without parameters gets a page card.
	 *
	 * @return AppRoute|null
	 */
	private function pageRoute(array $page, array $compiled, bool $withCard): ?AppRoute {
		[$pattern, $params] = $compiled;
		if ($params === []) {
			if ($withCard === false) {
				return null;
			}

			return $this->pageCard(pattern: $pattern, page: $page);
		}

		if (($page['type'] ?? null) !== 'detail' || self::identifierOf(params: $params) === null) {
			return null;
		}

		return $this->detailRoute(page: $page, compiled: $compiled);
	}//end pageRoute()

	/**
	 * The object route of a detail page, or null when its register or schema is bound by neither config nor path.
	 *
	 * @param array<string, mixed>                    $page     The pages entry.
	 * @param array{0: string, 1: array<int, string>} $compiled The compiled pattern and its placeholder names.
	 *
	 * @return AppRoute|null
	 */
	private function detailRoute(array $page, array $compiled): ?AppRoute {
		$params = $compiled[1];
		$config = [];
		if (is_array($page['config'] ?? null) === true) {
			$config = $page['config'];
		}

		$register = self::literalSlug(value: $config['register'] ?? null, boundByPath: in_array('register', $params, true));
		$schema   = self::literalSlug(value: $config['schema'] ?? null, boundByPath: in_array('schema', $params, true));
		if ($register === false || $schema === false) {
			return null;
		}

		$binding = ['source' => AppRoute::SOURCE_DETAIL, 'register' => $register, 'schema' => $schema, 'pageId' => self::pageIdOf(page: $page)];
		return $this->objectRoute(compiled: $compiled, binding: $binding);
	}//end detailRoute()

	/**
	 * An object route over a compiled pattern.
	 *
	 * @param array{0: string, 1: array<int, string>} $compiled The compiled pattern and its placeholder names.
	 * @param array<string, string|null>              $binding  The source, and the register, schema and page id when literal.
	 *
	 * @return AppRoute
	 */
	private function objectRoute(array $compiled, array $binding): AppRoute {
		[$pattern, $params] = $compiled;
		return new AppRoute(
			appId: $this->appId,
			kind: AppRoute::KIND_OBJECT,
			source: (string)($binding['source'] ?? AppRoute::SOURCE_DETAIL),
			pattern: $pattern,
			params: $params,
			identifier: self::identifierOf(params: $params),
			registerSlug: $binding['register'] ?? null,
			schemaSlug: $binding['schema'] ?? null,
			pageId: $binding['pageId'] ?? null,
		);
	}//end objectRoute()

	/**
	 * The page card route of a page without parameters, with the page's title and icon.
	 *
	 * @param string               $pattern The compiled pattern.
	 * @param array<string, mixed> $page    The pages entry.
	 *
	 * @return AppRoute
	 */
	private function pageCard(string $pattern, array $page): AppRoute {
		return new AppRoute(
			appId: $this->appId,
			kind: AppRoute::KIND_PAGE,
			source: AppRoute::SOURCE_PAGE,
			pattern: $pattern,
			params: [],
			pageId: self::pageIdOf(page: $page),
			title: self::text(value: $page['title'] ?? null),
			icon: self::text(value: $page['icon'] ?? null),
			permission: self::text(value: $page['permission'] ?? null),
		);
	}//end pageCard()

	/**
	 * Log a deep link that names no object of its own app, and skip it.
	 *
	 * @param string $template The deep link's URL template.
	 *
	 * @return null
	 */
	private function skipped(string $template): null {
		$this->logger?->debug(
			message: '[AppRouteIndex] Skipped a deep link of {app} that names no object of its own app: {template}',
			context: ['app' => $this->appId, 'template' => $template]
		);
		return null;
	}//end skipped()

	/**
	 * Keep the first route per pattern, placeholder names aside; deep links come first, so they win.
	 *
	 * @param array<int, AppRoute> $routes The routes in declaration order.
	 *
	 * @return array<int, AppRoute>
	 */
	private function withoutDuplicates(array $routes): array {
		$kept = [];
		foreach ($routes as $route) {
			$key = (string)preg_replace('/\(\?P<[^>]+>/', '(', $route->pattern);
			if (isset($kept[$key]) === true) {
				$this->logger?->debug(
					message: '[AppRouteIndex] {app} declares {pattern} twice; the {winner} declaration wins',
					context: ['app' => $this->appId, 'pattern' => $route->pattern, 'winner' => $kept[$key]->source]
				);
				continue;
			}

			$kept[$key] = $route;
		}

		return array_values($kept);
	}//end withoutDuplicates()

	/**
	 * A literal slug from a page's config, null when the path binds it, false when neither does.
	 *
	 * @param mixed $value       The config value.
	 * @param bool  $boundByPath Whether a path parameter binds it instead.
	 *
	 * @return string|null|false
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the one fact that decides between a path-bound and a literal slug.
	 */
	private static function literalSlug(mixed $value, bool $boundByPath): string|null|false {
		if ($boundByPath === true) {
			return null;
		}

		if (is_string($value) === true && preg_match('/^[A-Za-z0-9_-]+$/', $value) === 1) {
			return $value;
		}

		return false;
	}//end literalSlug()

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
	 * Whether a page may get a page card: not when the manifest says `references.pages: false`
	 * or lists the page's id under `references.excludePages`.
	 *
	 * @param array<string, mixed> $page       The pages entry.
	 * @param array<mixed>         $references The manifest's `references` block, or an empty array.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	private static function pageCardAllowed(array $page, array $references): bool {
		if (($references['pages'] ?? true) === false) {
			return false;
		}

		$excluded = $references['excludePages'] ?? [];
		$pageId   = self::pageIdOf(page: $page);
		if ($pageId === null || is_array($excluded) === false) {
			return true;
		}

		return in_array($pageId, $excluded, true) === false;
	}//end pageCardAllowed()

	/**
	 * The manifest page id, or null.
	 *
	 * @param array<string, mixed> $page The pages entry.
	 *
	 * @return string|null
	 */
	private static function pageIdOf(array $page): ?string {
		if (isset($page['id']) === true) {
			return (string)$page['id'];
		}

		return null;
	}//end pageIdOf()

	/**
	 * Whether every value is a string.
	 *
	 * @param array<int, mixed> $values The values.
	 *
	 * @return bool
	 */
	private static function allStrings(array $values): bool {
		return count(array_filter($values, 'is_string')) === count($values);
	}//end allStrings()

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
	private static function compilePath(string $path): array {
		$compiled = AppRoutePattern::compileAny(template: $path);
		if ($compiled === null) {
			return ['~(?!)~', []];
		}

		return [$compiled['regex'], $compiled['params']];
	}//end compilePath()

	/**
	 * The placeholder that names the object, or null.
	 *
	 * @param array<int, string> $params The placeholder names.
	 *
	 * @return string|null
	 */
	private static function identifierOf(array $params): ?string {
		foreach (AppRoutePattern::IDENTIFIERS as $name) {
			if (in_array($name, $params, true) === true) {
				return $name;
			}
		}

		return null;
	}//end identifierOf()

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
	}//end entries()
}//end class
