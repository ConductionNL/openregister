<?php

/**
 * The app's effective route table: what Nextcloud registers from routing
 * attributes plus appinfo/routes.php, compared with a snapshot.
 *
 * Moving routes from appinfo/routes.php to `#[FrontpageRoute]` attributes must
 * not change a single route: same Symfony name, verb, URL, requirements,
 * defaults and postfix. This test builds the table the way Nextcloud 32 does
 * (OC\Route\Router::getAttributeRoutes() then RouteParser) and compares it with
 * tests/Unit/Architecture/Fixtures/route-table.snapshot.json, taken from main
 * before the first route moved.
 *
 * It also guards registration ORDER. Attribute routes are registered before
 * routes.php, and across controller files in filesystem order. When a later
 * route's pattern also matches an earlier route's URL (the snapshot's
 * "precedes" pairs), the earlier one must still be registered first, and two
 * such routes may not both be attributes in different files, where their order
 * is not defined.
 *
 * Regenerate the snapshot only for a deliberate route change:
 * UPDATE_ROUTE_SNAPSHOT=1 vendor/bin/phpunit tests/Unit/Architecture/RouteTableSnapshotTest.php
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Middleware\Support\ApiPathAliases;
use OCP\AppFramework\Http\Attribute\Route as RouteAttribute;
use PHPUnit\Framework\TestCase;
use ReflectionAttribute;
use ReflectionClass;

class RouteTableSnapshotTest extends TestCase {

	private const APP = 'openregister';

	private const SNAPSHOT = __DIR__ . '/Fixtures/route-table.snapshot.json';

	/**
	 * The effective table in registration order. Each row: key, name, type,
	 * verb, url, requirements, defaults, postfix, source.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function effectiveRoutes(): array {
		$rows = [];
		foreach ($this->attributeRoutes() as $route) {
			$rows[] = $route;
		}

		$declared = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		foreach (['routes' => '', 'ocs' => 'ocs.'] as $type => $prefix) {
			foreach (($declared[$type] ?? []) as $route) {
				$rows[] = $this->row($route, $type, $prefix, 'appinfo/routes.php');
			}
		}
		foreach (($declared['resources'] ?? []) as $resource => $config) {
			foreach ($this->resourceRoutes((string) $resource, (string) $config['url']) as $route) {
				$rows[] = $this->row($route, 'routes', '', 'appinfo/routes.php');
			}
		}

		return $rows;
	}

	/**
	 * Attribute routes the way OC\Route\Router::getAttributeRoutes() collects
	 * them: only lib/Controller/*Controller.php, not recursive.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function attributeRoutes(): array {
		$dir   = dirname(__DIR__, 3) . '/lib/Controller';
		$files = glob($dir . '/*Controller.php') ?: [];
		$rows  = [];
		foreach ($files as $file) {
			// Only a file that names a routing attribute can declare one; the
			// others need not be loaded for this question.
			if (preg_match('/#\[\s*\\\\?(?:[A-Za-z0-9_]+\\\\)*(?:FrontpageRoute|ApiRoute|Route)\s*\(/', (string) file_get_contents($file)) !== 1) {
				continue;
			}

			$class = new ReflectionClass('OCA\\OpenRegister\\Controller\\' . basename($file, '.php'));
			foreach ($class->getMethods() as $method) {
				foreach ($method->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
					$route         = $attribute->newInstance();
					$array         = $route->toArray();
					$array['name'] = substr($class->getShortName(), 0, -10) . '#' . $method->getName();
					$type          = $route->getType();
					$rows[]        = $this->row($array, $type, $type === 'ocs' ? 'ocs.' : '', 'lib/Controller/' . basename($file));
				}
			}
		}

		return $rows;
	}

	/**
	 * @param array<string, mixed> $route
	 * @return array<string, mixed>
	 */
	private function row(array $route, string $type, string $prefix, string $source): array {
		[$controller, $action] = explode('#', (string) $route['name'], 2);
		$postfix      = (string) ($route['postfix'] ?? '');
		$requirements = (array) ($route['requirements'] ?? []);
		$defaults     = (array) ($route['defaults'] ?? []);
		ksort($requirements);
		ksort($defaults);
		$name = strtolower($prefix . self::APP . '.' . $controller . '.' . $action . $postfix);
		$verb = strtoupper((string) ($route['verb'] ?? 'GET'));
		$url  = (string) $route['url'];

		return [
			'key'          => $verb . ' ' . $url . ' ' . $name,
			'name'         => $name,
			'type'         => $type,
			'verb'         => $verb,
			'url'          => $url,
			'requirements' => $requirements,
			'defaults'     => $defaults,
			'postfix'      => $postfix,
			'root'         => (string) ($route['root'] ?? ''),
			'source'       => $source,
		];
	}

	/**
	 * @return list<array<string, string>>
	 */
	private function resourceRoutes(string $resource, string $url): array {
		$name = lcfirst($resource);
		$url  = '/' . ltrim($url, '/');
		return [
			['name' => $name . '#index', 'verb' => 'GET', 'url' => $url],
			['name' => $name . '#show', 'verb' => 'GET', 'url' => $url . '/{id}'],
			['name' => $name . '#create', 'verb' => 'POST', 'url' => $url],
			['name' => $name . '#update', 'verb' => 'PUT', 'url' => $url . '/{id}'],
			['name' => $name . '#destroy', 'verb' => 'DELETE', 'url' => $url . '/{id}'],
		];
	}

	/**
	 * The comparable part of a row: everything but where it is declared.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function comparable(array $row): array {
		unset($row['source']);
		return $row;
	}

	private function pattern(string $url, array $requirements): string {
		$parts = preg_split('/(\{\w+\})/', $url, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
		$regex = '';
		foreach ($parts as $part) {
			if (preg_match('/^\{(\w+)\}$/', $part, $m) === 1) {
				$regex .= '(?:' . ($requirements[$m[1]] ?? '[^/]+') . ')';
				continue;
			}
			$regex .= preg_quote($part, '#');
		}
		return '#^' . $regex . '$#';
	}

	/**
	 * A concrete URL the route serves: every parameter filled with its
	 * default when it has one, else a plain segment.
	 */
	private function sample(string $url, array $defaults): string {
		$fill = static function (array $m) use ($defaults): string {
			if (array_key_exists($m[1], $defaults) === true) {
				return (string) $defaults[$m[1]];
			}
			return 'x1';
		};
		return (string) preg_replace_callback('/\{(\w+)\}/', $fill, $url);
	}

	/**
	 * Pairs [earlier key, later key] where the later route also matches the
	 * earlier route's URL and not the reverse, so the earlier one must stay first.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @return list<array{0: string, 1: string}>
	 */
	private function precedes(array $rows): array {
		$pairs = [];
		$count = count($rows);
		for ($i = 0; $i < $count; $i++) {
			$sampleI = $this->sample((string) $rows[$i]['url'], $rows[$i]['defaults']);
			$regexI  = $this->pattern((string) $rows[$i]['url'], $rows[$i]['requirements']);
			for ($j = $i + 1; $j < $count; $j++) {
				if ($rows[$i]['verb'] !== $rows[$j]['verb'] || $rows[$i]['type'] !== $rows[$j]['type']) {
					continue;
				}
				$regexJ = $this->pattern((string) $rows[$j]['url'], $rows[$j]['requirements']);
				if (@preg_match($regexJ, $sampleI) === 1
					&& @preg_match($regexI, $this->sample((string) $rows[$j]['url'], $rows[$j]['defaults'])) !== 1
				) {
					$pairs[] = [(string) $rows[$i]['key'], (string) $rows[$j]['key']];
				}
			}
		}
		return $pairs;
	}

	/**
	 * @return array{routes: list<array<string, mixed>>, precedes: list<array{0: string, 1: string}>}
	 */
	private function snapshot(): array {
		if (getenv('UPDATE_ROUTE_SNAPSHOT') === '1') {
			$rows     = $this->effectiveRoutes();
			$snapshot = [
				'routes'   => array_map(fn (array $r): array => $this->comparable($r), $rows),
				'precedes' => $this->precedes($rows),
			];
			// One route per line: a moved route shows up as a one-line diff.
			$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
			$lines = [];
			foreach (['routes', 'precedes'] as $part) {
				$items   = array_map(static fn (array $item): string => '    ' . json_encode($item, $flags), $snapshot[$part]);
				$lines[] = '  "' . $part . '": [' . "\n" . implode(",\n", $items) . "\n  ]";
			}
			file_put_contents(self::SNAPSHOT, "{\n" . implode(",\n", $lines) . "\n}\n");
		}
		$this->assertFileExists(self::SNAPSHOT);
		return json_decode((string) file_get_contents(self::SNAPSHOT), true, 512, JSON_THROW_ON_ERROR);
	}

	public function testEveryRouteMatchesTheSnapshot(): void {
		$expected = [];
		foreach ($this->snapshot()['routes'] as $row) {
			$expected[$row['key']] = $row;
		}
		$actual = [];
		foreach ($this->effectiveRoutes() as $row) {
			$actual[$row['key']] = $this->comparable($row);
		}

		$missing = array_keys(array_diff_key($expected, $actual));
		$added   = array_keys(array_diff_key($actual, $expected));
		$changed = [];
		foreach (array_intersect_key($expected, $actual) as $key => $row) {
			if ($row !== $actual[$key]) {
				$changed[] = $key;
			}
		}
		sort($missing);
		sort($added);
		sort($changed);

		$this->assertSame(
			['missing' => [], 'added' => [], 'changed' => []],
			['missing' => $missing, 'added' => $added, 'changed' => $changed],
			'the effective route table differs from the snapshot (a moved route must keep name, verb, URL, requirements, defaults and postfix)'
		);
	}

	public function testOrderDependentRoutesKeepTheirOrder(): void {
		$rows     = $this->effectiveRoutes();
		$position = [];
		$source   = [];
		foreach ($rows as $index => $row) {
			$position[$row['key']] ??= $index;
			$source[$row['key']]   ??= $row['source'];
		}

		$broken = [];
		foreach ($this->snapshot()['precedes'] as [$first, $second]) {
			if (isset($position[$first], $position[$second]) === false) {
				continue;
			}
			if ($position[$first] > $position[$second]) {
				$broken[] = $first . '  must precede  ' . $second;
				continue;
			}
			if ($source[$first] !== 'appinfo/routes.php'
				&& $source[$second] !== 'appinfo/routes.php'
				&& $source[$first] !== $source[$second]
			) {
				$broken[] = $first . '  and  ' . $second . '  are attributes in different files (order undefined)';
			}
		}

		$this->assertSame([], $broken, 'a route that must be matched first no longer is');
	}

	public function testTheSnapshotIsNotEmpty(): void {
		// A snapshot of nothing would make both tests above pass on any table.
		$this->assertGreaterThan(1000, count($this->snapshot()['routes']));
	}
}
