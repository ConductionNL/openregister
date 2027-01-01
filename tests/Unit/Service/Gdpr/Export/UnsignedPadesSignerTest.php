<?php

/**
 * The placeholder signer of a data subject's export bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Export;

use OCA\OpenRegister\Service\Gdpr\Export\PadesSigner;
use OCA\OpenRegister\Service\Gdpr\Export\SignedBundle;
use OCA\OpenRegister\Service\Gdpr\Export\UnsignedPadesSigner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Until a PAdES library is wired in, the bundle is returned unchanged, hashed and marked unsigned.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Export\UnsignedPadesSigner::class)]
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Export\SignedBundle::class)]
final class UnsignedPadesSignerTest extends TestCase {

	/**
	 * The bytes come back as given, with their SHA-256 hash, unsigned and pending the library.
	 *
	 * @return void
	 */
	public function testTheBundleIsHashedAndMarkedUnsigned(): void {
		$signer = new UnsignedPadesSigner();
		$bytes  = "%PDF-1.7\nexport";

		$bundle = $signer->sign(bytes: $bytes);

		$this->assertInstanceOf(PadesSigner::class, $signer);
		$this->assertSame($bytes, $bundle->getBytes());
		$this->assertSame('sha256:' . hash('sha256', $bytes), $bundle->getContentHash());
		$this->assertFalse($bundle->isSigned());
		$this->assertSame(UnsignedPadesSigner::STATE_PENDING_LIBRARY, $bundle->getSignatureState());
		$this->assertSame('pending PAdES-LTV library', $bundle->getSignatureState());
		$this->assertSame('application/pdf', $bundle->getMimeType());
	}//end testTheBundleIsHashedAndMarkedUnsigned()

	/**
	 * An empty bundle gets the hash of the empty string.
	 *
	 * @return void
	 */
	public function testAnEmptyBundleHasTheEmptyHash(): void {
		$this->assertSame(
			'sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
			(new UnsignedPadesSigner())->sign(bytes: '')->getContentHash()
		);
	}//end testAnEmptyBundleHasTheEmptyHash()

	/**
	 * A signed bundle reports exactly what it was built with.
	 *
	 * @return void
	 */
	public function testASignedBundleKeepsItsFields(): void {
		$bundle = new SignedBundle(bytes: 'b', contentHash: 'sha256:x', signed: true, signatureState: 'PAdES-LTV');

		$this->assertSame('b', $bundle->getBytes());
		$this->assertSame('sha256:x', $bundle->getContentHash());
		$this->assertTrue($bundle->isSigned());
		$this->assertSame('PAdES-LTV', $bundle->getSignatureState());
		$this->assertSame('application/pdf', $bundle->getMimeType());
	}//end testASignedBundleKeepsItsFields()
}//end class
