<?php

/**
 * Unit tests for PersonalTokenSession.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\PersonalTokenSession;
use OCP\Authentication\Token\IProvider as ITokenProvider;
use OCP\Authentication\Token\IToken;
use OCP\ISession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PersonalTokenSession::class)]
final class PersonalTokenSessionTest extends TestCase {

	private function session(mixed $stored): PersonalTokenSession {
		$session = $this->createMock(ISession::class);
		$session->method('get')->with('app_password')->willReturn($stored);

		return new PersonalTokenSession($session, $this->createMock(ITokenProvider::class));
	}//end session()

	public function testTheSessionsAppPasswordIsReturned(): void {
		$this->assertSame('secret-app-password', $this->session('secret-app-password')->password());
	}//end testTheSessionsAppPasswordIsReturned()

	public function testNoPasswordAnEmptyOneOrANonStringIsNull(): void {
		$this->assertNull($this->session(null)->password());
		$this->assertNull($this->session('')->password());
		$this->assertNull($this->session(42)->password());
	}//end testNoPasswordAnEmptyOneOrANonStringIsNull()

	public function testAnUnreadableSessionHasNoPassword(): void {
		$session = $this->createMock(ISession::class);
		$session->method('get')->willThrowException(new RuntimeException('session closed'));

		$this->assertNull((new PersonalTokenSession($session, $this->createMock(ITokenProvider::class)))->password());
	}//end testAnUnreadableSessionHasNoPassword()

	public function testTheTokenIsResolvedThroughTheProviderAndItsFailureSurfaces(): void {
		$token = $this->createMock(IToken::class);
		$provider = $this->createMock(ITokenProvider::class);
		$provider->method('getToken')->willReturnCallback(
			static fn (string $password): IToken => $password === 'good' ? $token : throw new RuntimeException('no such token')
		);
		$tokens = new PersonalTokenSession($this->createMock(ISession::class), $provider);

		$this->assertSame($token, $tokens->tokenOf('good'));
		$this->expectException(RuntimeException::class);
		$tokens->tokenOf('bad');
	}//end testTheTokenIsResolvedThroughTheProviderAndItsFailureSurfaces()
}//end class
