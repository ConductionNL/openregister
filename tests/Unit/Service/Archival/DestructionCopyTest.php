<?php

/**
 * Tests for what a destruction copy tells the audit trail.
 *
 * Pins `DestructionCopy::auditContext()`: a copy in the clear names only its
 * path, and an encrypted copy also names the fingerprint of its export key.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DestructionCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for auditContext().
 */
#[CoversClass(DestructionCopy::class)]
class DestructionCopyTest extends TestCase {

	/**
	 * A copy in the clear records only where it lies.
	 *
	 * @return void
	 */
	public function testACopyInTheClearNamesOnlyItsPath(): void {
		$copy = new DestructionCopy(path: '/exports/destruction-42.zip');

		$this->assertNull(actual: $copy->keyFingerprint);
		$this->assertSame(expected: ['copy' => '/exports/destruction-42.zip'], actual: $copy->auditContext());
	}//end testACopyInTheClearNamesOnlyItsPath()

	/**
	 * An encrypted copy also records the fingerprint of the key that sealed it.
	 *
	 * @return void
	 */
	public function testAnEncryptedCopyAlsoNamesItsKeyFingerprint(): void {
		$copy = new DestructionCopy(path: '/exports/destruction-42.zip.age', keyFingerprint: 'SHA256:9f2c1a');

		$this->assertSame(
			expected: ['copy' => '/exports/destruction-42.zip.age', 'copyKeyFingerprint' => 'SHA256:9f2c1a'],
			actual: $copy->auditContext()
		);
	}//end testAnEncryptedCopyAlsoNamesItsKeyFingerprint()

	/**
	 * An empty fingerprint is still a fingerprint: only null means a copy in the clear.
	 *
	 * @return void
	 */
	public function testAnEmptyFingerprintIsKeptRatherThanDropped(): void {
		$copy = new DestructionCopy(path: '/exports/destruction-42.zip', keyFingerprint: '');

		$this->assertSame(expected: ['copy' => '/exports/destruction-42.zip', 'copyKeyFingerprint' => ''], actual: $copy->auditContext());
	}//end testAnEmptyFingerprintIsKeptRatherThanDropped()
}//end class
