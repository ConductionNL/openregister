<?php

/**
 * Tail tests for CredentialAppTokenService: claims that cannot be encoded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ICredentialsManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A credential id that is not valid UTF-8 cannot be put in a token, so none is issued.
 */
#[CoversClass(CredentialAppTokenService::class)]
#[UsesClass(CredentialAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerTokenBinding::class)]
final class CredentialAppTokenServiceTailTest extends TestCase {

	/**
	 * The refusal names the encoding failure and never the secret.
	 *
	 * @return void
	 */
	public function testAnUnencodableClaimIsRefused(): void {
		$credentials = $this->createMock(ICredentialsManager::class);
		$credentials->method('retrieve')->willReturn('app-secret');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1700000000);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Failed to encode token payload');

		(new CredentialAppTokenService($credentials, $this->createMock(ISecureRandom::class), $time))->issueToken('dossiq', "cred-\xB1\x31");
	}//end testAnUnencodableClaimIsRefused()
}//end class
