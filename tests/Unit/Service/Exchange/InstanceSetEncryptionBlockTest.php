<?php

/**
 * InstanceSetEncryption: the encryption block of a job, read against the
 * file it will decrypt.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstanceSetEncryption::class)]
#[UsesClass(EncryptedSetHeader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\JobKeyRequest::class)]
final class InstanceSetEncryptionBlockTest extends TestCase {

	private ExportKeyService&MockObject $keys;

	private OneUseJobKey&MockObject $jobKeys;

	/**
	 * Fresh doubles; nothing is to be stored or derived.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->keys    = $this->createMock(ExportKeyService::class);
		$this->jobKeys = $this->createMock(OneUseJobKey::class);
		$this->keys->expects($this->never())->method('passphraseKey');
		$this->jobKeys->expects($this->never())->method('store');
	}//end setUp()

	/**
	 * The encryption over an active organisation.
	 *
	 * @return InstanceSetEncryption The encryption.
	 */
	private function encryption(): InstanceSetEncryption {
		$organisation = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisation->method('activeOrganisationUuid')->willReturn('org-1');

		return new InstanceSetEncryption($this->keys, $this->jobKeys, $organisation);
	}//end encryption()

	/**
	 * Every empty block means the job is not encrypted.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function emptyBlocks(): array {
		return ['null' => [null], 'empty text' => [''], 'empty list' => [[]]];
	}//end emptyBlocks()

	/**
	 * An empty block gives no key entry.
	 *
	 * @param mixed $block The block.
	 *
	 * @return void
	 */
	#[DataProvider('emptyBlocks')]
	public function testAnEmptyBlockIsNoEncryption(mixed $block): void {
		$this->assertNull($this->encryption()->forJob($block, 'job', 'alice'));
	}//end testAnEmptyBlockIsNoEncryption()

	/**
	 * Refused blocks, and the file header they are read against.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function refusedBlocks(): array {
		return [
			'key mode without keyId'          => [['mode' => 'key'], 'none', 'An encryption block with mode key names a keyId.'],
			'key mode on a passphrase set'    => [['mode' => 'key', 'keyId' => 'k1'], 'passphrase', 'This set was encrypted with a passphrase.'],
			'passphrase mode without one'     => [['mode' => 'passphrase', 'passphrase' => 42], 'none', 'An encryption block with mode passphrase names a passphrase.'],
			'passphrase mode on a key set'    => [['mode' => 'passphrase', 'passphrase' => 'geheim'], 'key', 'This set was encrypted with an export key.'],
		];
	}//end refusedBlocks()

	/**
	 * A block that does not fit itself or the file is refused before any key is made.
	 *
	 * @param array<string, mixed> $block   The block.
	 * @param string               $header  Which header the file carries: none, key or passphrase.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedBlocks')]
	public function testABlockThatDoesNotFitIsRefused(array $block, string $header, string $message): void {
		$fileHeader = match ($header) {
			'key'        => EncryptedSetHeader::forKey(random_bytes(32)),
			'passphrase' => EncryptedSetHeader::forPassphrase(random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES), 2, 67108864),
			default      => null,
		};

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->encryption()->forJob($block, 'job', 'alice', $fileHeader);
	}//end testABlockThatDoesNotFitIsRefused()

	/**
	 * A key block read against a key set names the key and the organisation.
	 *
	 * @return void
	 */
	public function testAKeyBlockOnAKeySetIsAccepted(): void {
		$this->assertSame(
			['mode' => 'key', 'keyId' => 'k1', 'organisation' => 'org-1'],
			$this->encryption()->forJob(['mode' => 'key', 'keyId' => 'k1'], 'job', 'alice', EncryptedSetHeader::forKey(random_bytes(32)))
		);
	}//end testAKeyBlockOnAKeySetIsAccepted()
}//end class
