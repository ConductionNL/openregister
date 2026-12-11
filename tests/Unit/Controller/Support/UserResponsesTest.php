<?php

/**
 * Unit test for UserResponses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\UserResponses;
use OCA\OpenRegister\Service\SecurityHeadersInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * Every user-route response passes the security headers; runtime errors keep their code.
 *
 * @covers \OCA\OpenRegister\Controller\Support\UserResponses
 */
class UserResponsesTest extends TestCase {
	/**
	 * The responses under test or its double.
	 *
	 * @var UserResponses
	 */
	private UserResponses $responses;

	protected function setUp(): void {
		$security = $this->createMock(SecurityHeadersInterface::class);
		$security->method('addSecurityHeaders')->willReturnCallback(
			static function (JSONResponse $response): JSONResponse {
				$response->addHeader('X-Secured', 'yes');
				return $response;
			}
		);
		$this->responses = new UserResponses(securityService: $security);
	}

	public function testSecuredWrapsTheDataAndAddsTheHeaders(): void {
		$response = $this->responses->secured(['a' => 1], 201);

		$this->assertSame(['a' => 1], $response->getData());
		$this->assertSame(201, $response->getStatus());
		$this->assertSame('yes', $response->getHeaders()['X-Secured']);
	}

	public function testSecuredDefaultsTo200(): void {
		$this->assertSame(200, $this->responses->secured([])->getStatus());
	}

	public function testErrorIsASecuredErrorBody(): void {
		$response = $this->responses->error('nope', 403);

		$this->assertSame(['error' => 'nope'], $response->getData());
		$this->assertSame(403, $response->getStatus());
		$this->assertSame('yes', $response->getHeaders()['X-Secured']);
	}
}
