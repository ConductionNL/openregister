<?php

/**
 * OpenRegister runs without an external search index: no route, service or job of the former one remains.
 *
 * The Solr-era surface was removed by the remove-solr-and-publishing change. This test keeps it removed:
 * no declared route answers a former search-index path, no class of the former backend exists under
 * lib/, and no warmup job is registered in appinfo/info.xml or the Application.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes;
use PHPUnit\Framework\TestCase;

/**
 * Guards that the former search-index surface stays gone.
 */
class NoSearchIndexSurfaceTest extends TestCase {

	/**
	 * Paths of the former search-index surface, as the spec names them.
	 */
	private const FORMER_PATHS = [
		'/api/solr/collections',
		'/api/solr/status',
		'/api/settings/solr',
		'/api/settings/solr/test',
		'/api/search/semantic',
		'/api/search/hybrid',
	];

	/**
	 * Every declared route as [verb, url pattern], the versioned `{action}` segment left out.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	private static function declaredRoutes(): array {
		$table  = DeclaredRoutes::expanded();
		$routes = [];
		foreach (['routes', 'ocs'] as $type) {
			foreach (($table[$type] ?? []) as $route) {
				$routes[] = [strtoupper((string)($route['verb'] ?? 'GET')), str_replace('{action}', '', (string)($route['url'] ?? ''))];
			}
		}

		foreach (($table['resources'] ?? []) as $resource) {
			$url      = (string)($resource['url'] ?? '');
			$routes[] = ['GET', $url];
			$routes[] = ['GET', $url.'/{id}'];
		}

		return $routes;
	}//end declaredRoutes()

	/**
	 * Whether a route URL pattern matches a concrete path, each placeholder standing for one segment.
	 *
	 * @param string $pattern The route URL, with `{name}` placeholders.
	 * @param string $path    The concrete path.
	 *
	 * @return bool
	 */
	private static function routeMatches(string $pattern, string $path): bool {
		$regex = '#^'.preg_replace('/\\\\\{[^}]*\\\\\}/', '[^/]+', preg_quote('/'.ltrim($pattern, '/'), '#')).'$#';

		return preg_match($regex, $path) === 1;
	}//end routeMatches()

	/**
	 * No declared route answers a former search-index path, so each one is a 404, and no route lives under its prefixes.
	 *
	 * @spec openspec/specs/search-index/spec.md#scenario-former-search-index-routes-are-gone
	 *
	 * @return void
	 */
	public function testNoDeclaredRouteAnswersAFormerSearchIndexPath(): void {
		$routes = self::declaredRoutes();
		$this->assertGreaterThan(100, count($routes), 'the route table must be read, or this test proves nothing');

		foreach ($routes as [$verb, $url]) {
			$this->assertDoesNotMatchRegularExpression('#^/?api/(settings/)?solr\b#i', $url, $verb.' '.$url.' is a former search-index route');
			foreach (self::FORMER_PATHS as $path) {
				$this->assertFalse(self::routeMatches(pattern: $url, path: $path), $verb.' '.$url.' answers the former path '.$path);
			}
		}

		$controllers = glob(dirname(__DIR__, 3).'/lib/Controller/*Solr*.php');
		$this->assertSame([], $controllers, 'no Solr controller may remain');
	}//end testNoDeclaredRouteAnswersAFormerSearchIndexPath()

	/**
	 * The matcher reads a placeholder as one segment, so the route test above can fail.
	 *
	 * @return void
	 */
	public function testTheMatcherFindsAPathAPlaceholderCovers(): void {
		$this->assertTrue(self::routeMatches(pattern: '/api/{register}/{schema}', path: '/api/solr/collections'));
		$this->assertTrue(self::routeMatches(pattern: '/api/search/semantic', path: '/api/search/semantic'));
		$this->assertFalse(self::routeMatches(pattern: '/api/search/files/semantic', path: '/api/search/semantic'));
		$this->assertFalse(self::routeMatches(pattern: '/api/{register}', path: '/api/solr/collections'));
	}//end testTheMatcherFindsAPathAPlaceholderCovers()

	/**
	 * No class of the former search backend exists, so the container cannot resolve one, and no warmup job is registered.
	 *
	 * @spec openspec/specs/search-index/spec.md#scenario-no-search-index-services-are-registered
	 *
	 * @return void
	 */
	public function testNoSearchIndexServiceOrWarmupJobIsRegistered(): void {
		$root  = dirname(__DIR__, 3);
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/lib', \FilesystemIterator::SKIP_DOTS));
		$found = [];
		foreach ($files as $file) {
			$name = $file->getBasename('.php');
			if ($file->getExtension() === 'php' && preg_match('/^(SearchBackendInterface|IndexService|Solr\w*|Elastic\w*)$/', $name) === 1) {
				$found[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		$this->assertSame([], $found, 'a class of the former search backend is back');

		foreach (['OCA\\OpenRegister\\Service\\IndexService', 'OCA\\OpenRegister\\Service\\Index\\SearchBackendInterface'] as $class) {
			$this->assertFalse(class_exists($class) || interface_exists($class), $class.' must not resolve');
		}

		$registrations = (string)file_get_contents($root.'/appinfo/info.xml').(string)file_get_contents($root.'/lib/AppInfo/Application.php');
		foreach (['SolrWarmupJob', 'SolrNightlyWarmupJob'] as $job) {
			$this->assertStringNotContainsString($job, $registrations, $job.' must not be registered');
		}
	}//end testNoSearchIndexServiceOrWarmupJobIsRegistered()
}//end class
