<?php

/**
 * Unit tests for CredentialAccessDeniedException::afterLogging().
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The real reason goes to the server log only; the refusal carries the static message.
 */
final class CredentialAccessDeniedExceptionTest extends TestCase {

	public function testTheReasonIsLoggedAndKeptOutOfTheMessage(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			CredentialAccessDeniedException::LOG_PREFIX . 'scope mismatch',
			['credential' => 'cred-1']
		);

		$refusal = CredentialAccessDeniedException::afterLogging(logger: $logger, reason: 'scope mismatch', credentialId: 'cred-1');

		self::assertSame('Request not permitted', $refusal->getMessage());
		self::assertStringNotContainsString('scope mismatch', $refusal->getMessage());
	}//end testTheReasonIsLoggedAndKeptOutOfTheMessage()
}//end class
