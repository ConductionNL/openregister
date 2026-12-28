<?php

/**
 * InstanceSetEncryption: the passphrase path of a job entry, the missing
 * organisation and the key a job runs with.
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
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Exchange\JobKeyCredential;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstanceSetEncryption::class)]
#[UsesClass(EncryptedSetHeader::class)]
#[UsesClass(JobKeyRequest::class)]
#[UsesClass(JobKeyCredential::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetException::class)]
final class InstanceSetEncryptionPathsTest extends TestCase {

	/**
	 * Passphrase stretching and export keys.
	 *
	 * @var ExportKeyService&MockObject
	 */
	private ExportKeyService&MockObject $keys;

	/**
	 * The one-use job keys.
	 *
	 * @var OneUseJobKey&MockObject
	 */
	private OneUseJobKey&MockObject $jobKeys;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->keys    = $this->createMock(ExportKeyService::class);
		$this->jobKeys = $this->createMock(OneUseJobKey::class);
	}//end setUp()

	/**
	 * The encryption over the given active organisation.
	 *
	 * @param string|null $organisation The active organisation.
	 *
	 * @return InstanceSetEncryption The encryption.
	 */
	private function encryption(?string $organisation='org-1'): InstanceSetEncryption {
		$reader = $this->createMock(ActiveOrganisationReaderInterface::class);
		$reader->method('activeOrganisationUuid')->willReturn($organisation);

		return new InstanceSetEncryption($this->keys, $this->jobKeys, $reader);
	}//end encryption()

	/**
	 * A passphrase header with a fresh salt.
	 *
	 * @return EncryptedSetHeader The header.
	 */
	private static function passphraseHeader(): EncryptedSetHeader {
		return EncryptedSetHeader::forPassphrase(random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES), 2, 67108864);
	}//end passphraseHeader()

	/**
	 * Without an active organisation no block is accepted.
	 *
	 * @return void
	 */
	public function testABlockWithoutAnOrganisationIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(InstanceSetEncryption::NO_ORGANISATION);

		$this->encryption(null)->forJob(['mode' => 'key', 'keyId' => 'k1'], 'job', 'alice');
	}//end testABlockWithoutAnOrganisationIsRefused()

	/**
	 * A block that names no mode is refused.
	 *
	 * @return void
	 */
	public function testABlockWithoutAModeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An encryption block names mode passphrase or key.');

		$this->encryption()->forJob(['mode' => 'other'], 'job', 'alice');
	}//end testABlockWithoutAModeIsRefused()

	/**
	 * A key block with an empty keyId is refused.
	 *
	 * @return void
	 */
	public function testAnEmptyKeyIdIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An encryption block with mode key names a keyId.');

		$this->encryption()->forJob(['mode' => 'key', 'keyId' => ''], 'job', 'alice');
	}//end testAnEmptyKeyIdIsRefused()

	/**
	 * A key block on an export names the key without a file to check.
	 *
	 * @return void
	 */
	public function testAKeyBlockOnAnExportIsAccepted(): void {
		$this->assertSame(
			['mode' => 'key', 'keyId' => 'k1', 'organisation' => 'org-1'],
			$this->encryption()->forJob(['mode' => 'key', 'keyId' => 'k1'], 'job', 'alice')
		);
	}//end testAKeyBlockOnAnExportIsAccepted()

	/**
	 * An export's passphrase is stretched over a fresh header and stored as a one-use key.
	 *
	 * @return void
	 */
	public function testAPassphraseOnAnExportStoresAOneUseKey(): void {
		$header = self::passphraseHeader();
		$this->keys->expects($this->once())->method('passphraseHeader')->willReturn($header);
		$this->keys->expects($this->once())->method('passphraseKey')->with('geheim', $header)->willReturn(str_repeat('k', 32));
		$this->jobKeys->expects($this->once())->method('store')
			->with(
				$this->callback(static fn (JobKeyRequest $job): bool => $job->jobName === 'job' && $job->organisation === 'org-1' && $job->uid === 'alice'),
				str_repeat('k', 32)
			)
			->willReturn('cred-1');

		$this->assertSame(
			['mode' => 'passphrase', 'credential' => 'cred-1', 'organisation' => 'org-1', 'header' => base64_encode($header->bytes)],
			$this->encryption()->forJob(['mode' => 'passphrase', 'passphrase' => 'geheim'], 'job', 'alice')
		);
	}//end testAPassphraseOnAnExportStoresAOneUseKey()

	/**
	 * A load's passphrase is stretched with the file's own header.
	 *
	 * @return void
	 */
	public function testAPassphraseOnALoadUsesTheFileHeader(): void {
		$header = self::passphraseHeader();
		$this->keys->expects($this->never())->method('passphraseHeader');
		$this->keys->expects($this->once())->method('passphraseKey')->with('geheim', $header)->willReturn(str_repeat('k', 32));
		$this->jobKeys->method('store')->willReturn('cred-2');

		$entry = $this->encryption()->forJob(['mode' => 'passphrase', 'passphrase' => 'geheim'], 'load', 'bob', $header);

		$this->assertSame('cred-2', $entry['credential']);
		$this->assertSame(base64_encode($header->bytes), $entry['header']);
	}//end testAPassphraseOnALoadUsesTheFileHeader()

	/**
	 * A passphrase entry runs the work through the one-use key with the header it carries.
	 *
	 * @return void
	 */
	public function testAPassphraseEntryRunsWithTheCarriedHeader(): void {
		$header = self::passphraseHeader();
		$this->jobKeys->expects($this->once())->method('withKey')
			->willReturnCallback(static function (JobKeyCredential $credential, callable $work): mixed {
				return $work($credential->credentialId.'@'.$credential->organisation);
			});

		$result = $this->encryption()->withKey(
			['mode' => 'passphrase', 'credential' => 'cred-1', 'organisation' => 'org-1', 'header' => base64_encode($header->bytes)],
			null,
			static fn (string $key, EncryptedSetHeader $used): array => [$key, $used->bytes]
		);

		$this->assertSame(['cred-1@org-1', $header->bytes], $result);
	}//end testAPassphraseEntryRunsWithTheCarriedHeader()

	/**
	 * A passphrase entry read against a file runs with the file's header.
	 *
	 * @return void
	 */
	public function testAPassphraseEntryPrefersTheFileHeader(): void {
		$header = self::passphraseHeader();
		$this->jobKeys->method('withKey')
			->willReturnCallback(static fn (JobKeyCredential $credential, callable $work): mixed => $work('key'));

		$result = $this->encryption()->withKey(
			['mode' => 'passphrase', 'credential' => 'cred-1', 'organisation' => 'org-1', 'header' => 'not base64!'],
			$header,
			static fn (string $key, EncryptedSetHeader $used): EncryptedSetHeader => $used
		);

		$this->assertSame($header, $result);
	}//end testAPassphraseEntryPrefersTheFileHeader()

	/**
	 * A key entry writes with a header made for that key.
	 *
	 * @return void
	 */
	public function testAKeyEntryWritesWithAHeaderForTheKey(): void {
		$key = random_bytes(32);
		$this->keys->method('use')->with('k1', 'org-1')->willReturn($key);

		$result = $this->encryption()->withKey(
			['mode' => 'key', 'keyId' => 'k1', 'organisation' => 'org-1'],
			null,
			static fn (string $used, EncryptedSetHeader $header): array => [$used, $header->fields['keyFingerprint']]
		);

		$this->assertSame([$key, EncryptedSetHeader::fingerprint($key)], $result);
	}//end testAKeyEntryWritesWithAHeaderForTheKey()

	/**
	 * A key entry read against a passphrase file is refused before the work runs.
	 *
	 * @return void
	 */
	public function testAKeyEntryOnAPassphraseFileIsRefused(): void {
		$this->keys->method('use')->willReturn(random_bytes(32));

		$this->expectException(EncryptedSetException::class);

		$this->encryption()->withKey(
			['mode' => 'key', 'keyId' => 'k1', 'organisation' => 'org-1'],
			self::passphraseHeader(),
			static fn (): mixed => self::fail('the work must not run')
		);
	}//end testAKeyEntryOnAPassphraseFileIsRefused()
}//end class
