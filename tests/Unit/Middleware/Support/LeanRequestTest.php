<?php

/**
 * LeanRequestTest: the lean entry reads the request and rewrites it to its v1 route (ADR-015).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanRequest::class)]
class LeanRequestTest extends TestCase {

	/**
	 * A server array without method or URI reads as GET on /.
	 *
	 * @return void
	 */
	public function testDefaultsWhenTheServerArrayIsEmpty(): void {
		$request = LeanRequest::fromServer(server: []);

		self::assertSame('GET', $request->method);
		self::assertSame('/', $request->uri);
		self::assertSame('', $request->query());
	}//end testDefaultsWhenTheServerArrayIsEmpty()

	/**
	 * A v2 objects path, also behind index.php, becomes its v1 path; the query stays apart.
	 *
	 * @return void
	 */
	public function testV2PathBecomesItsV1Path(): void {
		$request = LeanRequest::fromServer(server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php/apps/openregister/api/v2/objects/perf/item?_limit=5']);

		self::assertSame('POST', $request->method);
		self::assertSame('/apps/openregister/api/v1/objects/perf/item', $request->v1Path());
		self::assertSame('_limit=5', $request->query());
	}//end testV2PathBecomesItsV1Path()

	/**
	 * A path that is not a v2 objects path is kept as it is.
	 *
	 * @return void
	 */
	public function testOtherPathIsKept(): void {
		$request = new LeanRequest(method: 'GET', uri: '/apps/openregister/api/v1/objects/perf/item/1');

		self::assertSame('/apps/openregister/api/v1/objects/perf/item/1', $request->v1Path());
	}//end testOtherPathIsKept()

	/**
	 * The rewrite points every script variable at index.php and keeps the query and the other keys.
	 *
	 * @return void
	 */
	public function testRewriteWithQuery(): void {
		$server  = ['REQUEST_URI' => '/apps/openregister/api/v2/objects/a/b?x=1', 'HTTP_HOST' => 'nc.test'];
		$request = LeanRequest::fromServer(server: $server);
		$out     = $request->rewrite(server: $server, root: '/var/www/nc');

		self::assertSame('/index.php', $out['SCRIPT_NAME']);
		self::assertSame('/var/www/nc/index.php', $out['SCRIPT_FILENAME']);
		self::assertSame('/index.php/apps/openregister/api/v1/objects/a/b', $out['PHP_SELF']);
		self::assertSame('/apps/openregister/api/v1/objects/a/b', $out['PATH_INFO']);
		self::assertSame('/index.php/apps/openregister/api/v1/objects/a/b?x=1', $out['REQUEST_URI']);
		self::assertSame('nc.test', $out['HTTP_HOST']);
	}//end testRewriteWithQuery()

	/**
	 * Without a query the rewritten URI has no question mark.
	 *
	 * @return void
	 */
	public function testRewriteWithoutQuery(): void {
		$request = new LeanRequest(method: 'GET', uri: '/apps/openregister/api/v2/objects/a/b');

		self::assertSame('/index.php/apps/openregister/api/v1/objects/a/b', $request->rewrite(server: [], root: '/nc')['REQUEST_URI']);
	}//end testRewriteWithoutQuery()

	/**
	 * The host is lower-cased and loses its port; a missing host is empty.
	 *
	 * @return void
	 */
	public function testHostWithoutPort(): void {
		self::assertSame('nc.example.org', LeanRequest::host(server: ['HTTP_HOST' => 'NC.Example.org:8443']));
		self::assertSame('', LeanRequest::host(server: []));
	}//end testHostWithoutPort()
}//end class
