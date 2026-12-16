<?php

/**
 * FieldEncryptionKeyRingTest
 *
 * The active key id falls back to the instance secret when the ring does not
 * hold the key it names, so a lost key never makes new values unwritable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * FieldEncryptionKeyRing::activeKeyId().
 */
#[CoversClass(FieldEncryptionKeyRing::class)]
class FieldEncryptionKeyRingTest extends TestCase {

	/**
	 * A ring whose settings hold the given ring JSON and active id.
	 *
	 * @param string $ring   The ring JSON.
	 * @param string $active The active key id.
	 *
	 * @return FieldEncryptionKeyRing
	 */
	private function ring(string $ring, string $active): FieldEncryptionKeyRing {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				FieldEncryptionKeyRing::CONFIG_KEYS => $ring,
				FieldEncryptionKeyRing::CONFIG_ACTIVE => $active,
				default => $default,
			}
		);

		return new FieldEncryptionKeyRing($config, $this->createMock(ISecureRandom::class));
	}//end ring()

	/**
	 * An active id the ring does not hold falls back to the instance secret.
	 *
	 * @return void
	 */
	public function testAnActiveIdTheRingDoesNotHoldFallsBackToTheInstanceSecret(): void {
		$this->assertSame('', $this->ring(ring: '{"k1":"s1"}', active: 'k2')->activeKeyId());
		$this->assertSame('', $this->ring(ring: 'not json', active: 'k1')->activeKeyId());
	}//end testAnActiveIdTheRingDoesNotHoldFallsBackToTheInstanceSecret()

	/**
	 * An active id the ring holds is the active id.
	 *
	 * @return void
	 */
	public function testAnActiveIdTheRingHoldsIsKept(): void {
		$this->assertSame('k1', $this->ring(ring: '{"k1":"s1"}', active: 'k1')->activeKeyId());
	}//end testAnActiveIdTheRingHoldsIsKept()
}//end class
