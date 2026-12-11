<?php

/**
 * FieldEncryptionHandler: a v2 envelope under a known key that does not decrypt is refused with the cause.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Exception\FieldDecryptionException;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(FieldEncryptionHandler::class)]
#[UsesClass(FieldDecryptionException::class)]
final class FieldEncryptionHandlerRotatedKeyTest extends TestCase {

	public function testAnEnvelopeThatDoesNotDecryptUnderItsKeyIsRefused(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('cipher', 'secret-k1')->willThrowException(new RuntimeException('HMAC does not match'));
		$ring = $this->createMock(FieldEncryptionKeyRing::class);
		$ring->method('secret')->with('k1')->willReturn('secret-k1');
		$handler = new FieldEncryptionHandler($crypto, $this->createMock(LoggerInterface::class), $ring);

		try {
			$handler->decryptValue(FieldEncryptionHandler::ENVELOPE_V2_PREFIX.'k1:cipher');
			$this->fail('A broken envelope decrypted.');
		} catch (FieldDecryptionException $e) {
			$this->assertSame('Failed to decrypt field value: HMAC does not match', $e->getMessage());
			$this->assertInstanceOf(RuntimeException::class, $e->getPrevious());
		}
	}
}
