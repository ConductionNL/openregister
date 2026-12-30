<?php

/**
 * GitHubApiCallTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\GitHubApiCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The method, path and body each kind of GitHub call carries.
 */
#[CoversClass(\OCA\OpenRegister\Service\Config\GitHubApiCall::class)]
class GitHubApiCallTest extends TestCase {

	/**
	 * A read is a GET without a body.
	 *
	 * @return void
	 */
	public function testAReadCarriesNoBody(): void {
		$call = GitHubApiCall::get(path: '/repos/acme/config');

		$this->assertSame(expected: 'GET', actual: $call->method);
		$this->assertSame(expected: '/repos/acme/config', actual: $call->path);
		$this->assertNull(actual: $call->body);
	}//end testAReadCarriesNoBody()

	/**
	 * A create is a POST with its JSON body.
	 *
	 * @return void
	 */
	public function testACreateIsAPostWithItsBody(): void {
		$call = GitHubApiCall::post(path: '/user/repos', body: '{"name":"config"}');

		$this->assertSame(expected: 'POST', actual: $call->method);
		$this->assertSame(expected: '/user/repos', actual: $call->path);
		$this->assertSame(expected: '{"name":"config"}', actual: $call->body);
	}//end testACreateIsAPostWithItsBody()

	/**
	 * A replace is a PUT with its JSON body.
	 *
	 * @return void
	 */
	public function testAReplaceIsAPutWithItsBody(): void {
		$call = GitHubApiCall::put(path: '/repos/acme/config/topics', body: '{"names":["openregister"]}');

		$this->assertSame(expected: 'PUT', actual: $call->method);
		$this->assertSame(expected: '/repos/acme/config/topics', actual: $call->path);
		$this->assertSame(expected: '{"names":["openregister"]}', actual: $call->body);
	}//end testAReplaceIsAPutWithItsBody()

	/**
	 * An update is a PATCH with its JSON body.
	 *
	 * @return void
	 */
	public function testAnUpdateIsAPatchWithItsBody(): void {
		$call = GitHubApiCall::patch(path: '/repos/acme/config/git/refs/heads/main', body: '{"sha":"abc"}');

		$this->assertSame(expected: 'PATCH', actual: $call->method);
		$this->assertSame(expected: '/repos/acme/config/git/refs/heads/main', actual: $call->path);
		$this->assertSame(expected: '{"sha":"abc"}', actual: $call->body);
	}//end testAnUpdateIsAPatchWithItsBody()
}//end class
