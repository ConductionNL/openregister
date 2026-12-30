<?php

/**
 * TenantKeyService refuses key material that decrypts to nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\TenantKeyService;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\TenantKeyService::class)]
final class TenantKeyServiceDecryptTest extends TestCase {

	/**
	 * Decrypt through the private helper with a crypto answering the given plaintext.
	 *
	 * @param string $plaintext What ICrypto::decrypt answers
	 *
	 * @return string
	 */
	private function decrypt(string $plaintext): string {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('cipher')->willReturn($plaintext);

		$service = new TenantKeyService(
			db: $this->createMock(IDBConnection::class),
			crypto: $crypto,
			logger: $this->createMock(LoggerInterface::class)
		);

		return (new \ReflectionMethod(TenantKeyService::class, 'decrypt'))->invoke($service, 'cipher', 'tenant-7');
	}//end decrypt()

	/**
	 * An empty plaintext is refused, naming the tenant.
	 *
	 * @return void
	 */
	public function testEmptyPlaintextIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("TenantKeyService: decryption returned empty string for tenant 'tenant-7'");
		$this->decrypt('');
	}//end testEmptyPlaintextIsRefused()

	/**
	 * Non-empty key material is returned as decrypted.
	 *
	 * @return void
	 */
	public function testKeyMaterialIsReturned(): void {
		$this->assertSame('k3y', $this->decrypt('k3y'));
	}//end testKeyMaterialIsReturned()
}//end class
