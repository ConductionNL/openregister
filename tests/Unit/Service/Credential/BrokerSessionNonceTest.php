<?php

/**
 * Unit tests for BrokerSessionNonce (#2718).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\BrokerSessionNonce;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class BrokerSessionNonceTest extends TestCase {

	private function nonces(?string $uid='alice', string $sessionId='sess-1', string $secret='instance-secret', bool $required=false): BrokerSessionNonce {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn($secret);
		$session = $this->createMock(ISession::class);
		$session->method('getId')->willReturn($sessionId);
		$userSession = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$userSession->method('getUser')->willReturn($user);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn($required);

		return new BrokerSessionNonce(config: $config, session: $session, userSession: $userSession, appConfig: $appConfig);
	}

	public function testAMintedNonceVerifiesForItsAppOnly(): void {
		$nonces = $this->nonces();
		$nonce = (string)$nonces->mint(appId: 'hermiq');

		$this->assertSame(64, strlen($nonce));
		$this->assertTrue($nonces->verify(appId: 'hermiq', nonce: $nonce));
		$this->assertFalse($nonces->verify(appId: 'dossiq', nonce: $nonce));
		$this->assertFalse($nonces->verify(appId: 'hermiq', nonce: ''));
	}

	public function testTheNonceIsBoundToUserAndSession(): void {
		$nonce = (string)$this->nonces()->mint(appId: 'hermiq');

		$this->assertFalse($this->nonces(uid: 'bob')->verify(appId: 'hermiq', nonce: $nonce));
		$this->assertFalse($this->nonces(sessionId: 'sess-2')->verify(appId: 'hermiq', nonce: $nonce));
		$this->assertFalse($this->nonces(secret: 'other-secret')->verify(appId: 'hermiq', nonce: $nonce));
	}

	public function testNoNonceWithoutUserSessionSecretOrApp(): void {
		$this->assertNull($this->nonces(uid: null)->mint(appId: 'hermiq'));
		$this->assertNull($this->nonces(sessionId: '')->mint(appId: 'hermiq'));
		$this->assertNull($this->nonces(secret: '')->mint(appId: 'hermiq'));
		$this->assertNull($this->nonces()->mint(appId: ' '));
		$this->assertFalse($this->nonces(uid: null)->verify(appId: 'hermiq', nonce: 'x'));
	}

	public function testRequiredReadsTheAppSetting(): void {
		$this->assertFalse($this->nonces()->required());
		$this->assertTrue($this->nonces(required: true)->required());
	}

	public function testASessionWithoutAnIdMintsNoNonce(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$session = $this->createMock(ISession::class);
		$session->expects($this->once())->method('getId')->willThrowException(new \RuntimeException('session not started'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$nonces = new BrokerSessionNonce(config: $config, session: $session, userSession: $userSession, appConfig: $this->createMock(IAppConfig::class));

		$this->assertNull($nonces->mint('integriq'));
	}
}
