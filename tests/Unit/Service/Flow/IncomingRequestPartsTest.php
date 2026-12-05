<?php

/**
 * The headers, query and method of the request a webhook flow receives.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\IncomingRequestParts;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for IncomingRequestParts.
 */
class IncomingRequestPartsTest extends TestCase {

	/**
	 * The server variables before the test.
	 *
	 * @var array<mixed>
	 */
	private array $server = [];

	/**
	 * The query variables before the test.
	 *
	 * @var array<mixed>
	 */
	private array $get = [];

	/**
	 * Keep the superglobals.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server = $_SERVER;
		$this->get    = $_GET;
	}//end setUp()

	/**
	 * Restore the superglobals.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_SERVER = $this->server;
		$_GET    = $this->get;
		parent::tearDown();
	}//end tearDown()

	/**
	 * HTTP_ variables and the two content variables become lower-case dashed headers; nothing else does.
	 *
	 * @return void
	 */
	public function testHeadersComeFromTheServerVariables(): void {
		$_SERVER = [
			'HTTP_X_SIGNATURE' => 'sha256=abc',
			'HTTP_USER_AGENT' => 'Leverancier/1.0',
			'CONTENT_TYPE' => 'application/json',
			'CONTENT_LENGTH' => 42,
			'REQUEST_METHOD' => 'post',
			'SERVER_NAME' => 'localhost',
			'HTTP_X_LIST' => ['niet', 'scalar'],
		];

		$this->assertSame(
			expected: [
				'x-signature' => 'sha256=abc',
				'user-agent' => 'Leverancier/1.0',
				'content-type' => 'application/json',
				'content-length' => '42',
			],
			actual: (new IncomingRequestParts())->headers()
		);
	}//end testHeadersComeFromTheServerVariables()

	/**
	 * The method is upper-cased and defaults to POST; the query is the query string's variables.
	 *
	 * @return void
	 */
	public function testTheMethodAndQuery(): void {
		$parts = new IncomingRequestParts();

		$_SERVER = ['REQUEST_METHOD' => 'put'];
		$this->assertSame(expected: 'PUT', actual: $parts->httpMethod());

		$_SERVER = [];
		$this->assertSame(expected: 'POST', actual: $parts->httpMethod());

		$_GET = ['token' => 'abc', 'page' => '2'];
		$this->assertSame(expected: ['token' => 'abc', 'page' => '2'], actual: $parts->query());
	}//end testTheMethodAndQuery()
}//end class
