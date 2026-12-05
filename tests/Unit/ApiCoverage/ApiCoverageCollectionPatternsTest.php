<?php

/**
 * ApiCoverageCollectionPatternsTest
 *
 * The test-script and idempotency patterns of api-test-coverage, checked on
 * every collection run-all.sh runs: every request asserts its response, a
 * successful register or schema create stores the new id, and a collection
 * that creates registers or schemas also deletes them again, so a second run
 * meets no data of the first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\ApiCoverage
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\ApiCoverage;

use PHPUnit\Framework\TestCase;

class ApiCoverageCollectionPatternsTest extends TestCase {

	/**
	 * The collections run-all.sh names, keyed by domain.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function collections(): array {
		$root = dirname(__DIR__, 3);
		$orchestrator = (string) file_get_contents($root.'/tests/newman/run-all.sh');
		preg_match_all('/^\s*\[([a-z0-9-]+)\]="\$REPO_ROOT\/([^"]+)"/m', $orchestrator, $rows, PREG_SET_ORDER);

		$collections = [];
		foreach ($rows as $row) {
			$collections[$row[1]] = json_decode((string) file_get_contents($root.'/'.$row[2]), true);
		}

		return $collections;
	}//end collections()

	/**
	 * Every request of a collection, with its folder path.
	 *
	 * @param array<int, array<string, mixed>> $items The collection's items.
	 * @param string                           $path  The folder path so far.
	 *
	 * @return array<int, array{path: string, item: array<string, mixed>}>
	 */
	private static function requests(array $items, string $path = ''): array {
		$requests = [];
		foreach ($items as $item) {
			$name = $path.'/'.(string) ($item['name'] ?? '');
			if (isset($item['item']) === true) {
				$requests = array_merge($requests, self::requests(items: $item['item'], path: $name));
				continue;
			}

			$requests[] = ['path' => $name, 'item' => $item];
		}

		return $requests;
	}//end requests()

	/**
	 * The test script of a request, as one string.
	 *
	 * @param array<string, mixed> $item The request item.
	 *
	 * @return string
	 */
	private static function testScript(array $item): string {
		$script = '';
		foreach (($item['event'] ?? []) as $event) {
			if (($event['listen'] ?? '') !== 'test') {
				continue;
			}

			$exec    = ($event['script']['exec'] ?? []);
			$script .= implode("\n", (array) $exec);
		}

		return trim($script);
	}//end testScript()

	/**
	 * The method and the url without query of a request.
	 *
	 * @param array<string, mixed> $item The request item.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function target(array $item): array {
		$url = $item['request']['url'] ?? '';
		if (is_array($url) === true) {
			$url = (string) ($url['raw'] ?? '');
		}

		return [(string) ($item['request']['method'] ?? 'GET'), explode('?', (string) $url)[0]];
	}//end target()

	public function testEveryRequestAssertsItsResponse(): void {
		$bare = [];
		foreach (self::collections() as $domain => $collection) {
			foreach (self::requests(items: $collection['item'] ?? []) as $request) {
				if (self::testScript(item: $request['item']) === '') {
					$bare[] = $domain.': '.$request['path'];
				}
			}
		}

		$this->assertSame([], $bare, 'Requests without a test script.');
	}//end testEveryRequestAssertsItsResponse()

	public function testASuccessfulRegisterOrSchemaCreateStoresTheNewId(): void {
		$unstored = [];
		foreach (self::collections() as $domain => $collection) {
			foreach (self::requests(items: $collection['item'] ?? []) as $request) {
				[$method, $url] = self::target(item: $request['item']);
				$script         = self::testScript(item: $request['item']);
				if ($method !== 'POST' || preg_match('#/api/(registers|schemas)$#', $url) !== 1) {
					continue;
				}

				// A create that is meant to be refused has no id to store.
				if (preg_match('/\b4\d\d\b/', $script) === 1) {
					continue;
				}

				if (preg_match('/\.set\(/', $script) !== 1) {
					$unstored[] = $domain.': '.$request['path'];
				}
			}
		}

		$this->assertSame([], $unstored, 'Register or schema creates whose id is not stored.');
	}//end testASuccessfulRegisterOrSchemaCreateStoresTheNewId()

	public function testACollectionDeletesTheRegistersAndSchemasItCreates(): void {
		$left = [];
		foreach (self::collections() as $domain => $collection) {
			$created = [];
			$deleted = [];
			foreach (self::requests(items: $collection['item'] ?? []) as $request) {
				[$method, $url] = self::target(item: $request['item']);
				if ($method === 'POST' && preg_match('#/api/(registers|schemas)$#', $url, $match) === 1) {
					$created[$match[1]] = true;
				}

				if ($method === 'DELETE' && preg_match('#/api/(registers|schemas)/[^/]+$#', $url, $match) === 1) {
					$deleted[$match[1]] = true;
				}
			}

			foreach (array_keys(array_diff_key($created, $deleted)) as $resource) {
				$left[] = $domain.': creates '.$resource.' and never deletes one';
			}
		}

		$this->assertSame([], $left, 'Collections that leave registers or schemas behind.');
	}//end testACollectionDeletesTheRegistersAndSchemasItCreates()
}//end class
