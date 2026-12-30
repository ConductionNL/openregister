<?php

/**
 * AuthenticationService against a real (local) token endpoint: the token is
 * read from the response where the configuration says, and DeCOS gets the
 * configuration minus its token URL as JSON.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AuthenticationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Loader\ArrayLoader;

require_once __DIR__ . '/LocalHttpStub.php';

#[CoversClass(\OCA\OpenRegister\Service\AuthenticationService::class)]
class AuthenticationServiceTokenEndpointTest extends TestCase {
	private static string $base = '';

	public static function setUpBeforeClass(): void {
		self::$base = LocalHttpStub::start();
	}//end setUpBeforeClass()

	public static function tearDownAfterClass(): void {
		LocalHttpStub::stop();
	}//end tearDownAfterClass()

	private function service(): AuthenticationService {
		return new AuthenticationService(new ArrayLoader());
	}//end service()

	/**
	 * @return array<string, mixed>
	 */
	private function passwordConfig(): array {
		return [
			'grant_type' => 'password',
			'scope' => 'api',
			'authentication' => 'body',
			'username' => 'alice',
			'password' => 'secret',
			'tokenUrl' => self::$base . '/token',
		];
	}//end passwordConfig()

	public function testThePasswordGrantReturnsTheAccessTokenOfTheResponse(): void {
		$token = $this->service()->fetchOAuthTokens($this->passwordConfig());

		self::assertSame('at:password:alice:api', $token);
	}//end testThePasswordGrantReturnsTheAccessTokenOfTheResponse()

	public function testATokenLocationPicksThatFieldOfTheResponse(): void {
		$config = $this->passwordConfig();
		$config['tokenLocation'] = 'id_token';

		$token = $this->service()->fetchOAuthTokens($config);

		// Body authentication sends no Authorization header, so the stub's id_token is bare.
		self::assertSame('it:', $token);
	}//end testATokenLocationPicksThatFieldOfTheResponse()

	public function testDecosGetsTheConfigurationWithoutTheTokenUrlAndReturnsTheToken(): void {
		$token = $this->service()->fetchDecosToken(['tokenUrl' => self::$base . '/decos', 'user' => 'bob']);

		self::assertSame('dt:bob:url-stripped', $token);
	}//end testDecosGetsTheConfigurationWithoutTheTokenUrlAndReturnsTheToken()

	public function testDecosHonoursATokenLocationAndDoesNotSendIt(): void {
		$token = $this->service()->fetchDecosToken(['tokenUrl' => self::$base . '/decos', 'user' => 'carol', 'tokenLocation' => 'alt']);

		self::assertSame('alt:carol', $token);
	}//end testDecosHonoursATokenLocationAndDoesNotSendIt()
}//end class
