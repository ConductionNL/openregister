<?php

/**
 * Tests for CredentialHmacVerifier: it asks the broker for a verdict, matches the signature and writes one audit line.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialHmacVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialHmacVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature::class)]
class CredentialHmacVerifierTest extends TestCase {
	private const SECRET  = 'unit-secret';
	private const MESSAGE = 'payload';

	public function testTheMatcherTheBrokerCallsComparesTheSignatureWithTheStoredSecret(): void {
		$broker = $this->createMock(type: CredentialBrokerService::class);
		$broker->expects($this->once())
			->method('matchInjectOnlySecret')
			->with('cred-1', 'openregister', 'alice', $this->callback(callback: 'is_callable'))
			->willReturnCallback(
				static function (string $credentialId, string $appId, string $actingUserId, callable $matches): string {
					$wrong = $matches('another-secret');
					$right = $matches(self::SECRET);
					return ($wrong === false && $right === true) ? 'valid' : 'invalid';
				}
			);

		$lines  = [];
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->willReturnCallback(
				static function (string $message, array $context) use (&$lines): void {
					$lines[] = [$message, $context];
				}
			);

		$verifier = new CredentialHmacVerifier(broker: $broker, logger: $logger);

		$this->assertTrue(condition: $verifier->verifyHmac(check: $this->check()));
		$this->assertSame(expected: '[CredentialBroker] hmac verification', actual: $lines[0][0]);
		$this->assertSame(
			expected: ['credential' => 'cred-1', 'app' => 'openregister', 'actingUser' => 'alice', 'result' => 'valid'],
			actual: $lines[0][1]
		);
	}//end testTheMatcherTheBrokerCallsComparesTheSignatureWithTheStoredSecret()

	public function testARefusalIsFalseAndAudited(): void {
		$broker = $this->createMock(type: CredentialBrokerService::class);
		$broker->method('matchInjectOnlySecret')->willReturn('refused: not an inject-only credential');

		$context = [];
		$logger  = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->willReturnCallback(
				static function (string $message, array $given) use (&$context): void {
					$context = $given;
				}
			);

		$verifier = new CredentialHmacVerifier(broker: $broker, logger: $logger);

		$this->assertFalse(condition: $verifier->verifyHmac(check: $this->check()));
		$this->assertSame(expected: 'refused: not an inject-only credential', actual: $context['result']);
	}//end testARefusalIsFalseAndAudited()

	/**
	 * A check signed with the unit secret.
	 *
	 * @return HmacCheck
	 */
	private function check(): HmacCheck {
		return new HmacCheck(
			credentialId: 'cred-1',
			appId: 'openregister',
			actingUserId: 'alice',
			signature: new HmacSignature(
				scheme: new HmacScheme(),
				message: self::MESSAGE,
				given: hash_hmac('sha256', self::MESSAGE, self::SECRET)
			)
		);
	}//end check()
}//end class
