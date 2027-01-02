<?php

/**
 * Unit tests for OutboundRequest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Outbound;

use OCA\OpenRegister\Service\Outbound\OutboundHttpClient;
use OCA\OpenRegister\Service\Outbound\OutboundRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The dependency an outbound request reaches.
 */
#[CoversClass(OutboundRequest::class)]
final class OutboundRequestTest extends TestCase {

	/**
	 * A named dependency wins over the host.
	 *
	 * @return void
	 */
	public function testANamedDependencyWinsOverTheHost(): void {
		$request = new OutboundRequest(uri: 'https://api.example.org/x', options: [OutboundHttpClient::DEPENDENCY_OPTION => 'kvk']);

		self::assertSame(expected: 'kvk', actual: $request->dependency());
	}//end testANamedDependencyWinsOverTheHost()

	/**
	 * Without a name, or with a blank one, the URI's host is the dependency.
	 *
	 * @return void
	 */
	public function testTheHostIsTheDependencyWithoutAName(): void {
		$plain = new OutboundRequest(uri: 'https://api.example.org/x', options: []);
		$blank = new OutboundRequest(uri: 'https://api.example.org/x', options: [OutboundHttpClient::DEPENDENCY_OPTION => '  ']);

		self::assertSame(expected: 'api.example.org', actual: $plain->dependency());
		self::assertSame(expected: 'api.example.org', actual: $blank->dependency());
	}//end testTheHostIsTheDependencyWithoutAName()

	/**
	 * A URI that names no host reaches no dependency, and the options travel unchanged.
	 *
	 * @return void
	 */
	public function testAUriWithoutAHostReachesNoDependency(): void {
		$request = new OutboundRequest(uri: '/relative/path', options: ['timeout' => 5]);

		self::assertNull(actual: $request->dependency());
		self::assertSame(expected: ['timeout' => 5], actual: $request->options);
		self::assertSame(expected: '/relative/path', actual: $request->uri);
	}//end testAUriWithoutAHostReachesNoDependency()
}//end class
