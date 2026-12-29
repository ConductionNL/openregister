<?php

/**
 * OpenRegister InstanceSetEncryption
 *
 * Turns the encryption choice of an instance set export or load into what a
 * background job may carry, and hands the job its key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Exchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Exchange;

use InvalidArgumentException;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;

/**
 * The encryption choice of one export or load (design D-2, D-3, D-7).
 *
 * The request names `{"mode": "passphrase", "passphrase": "..."}` or
 * `{"mode": "key", "keyId": "<credential uuid>"}`. A passphrase is stretched
 * at once and the key placed in the broker as a one-use job key, so the job's
 * stored arguments hold only the credential id, the organisation and the
 * cleartext header; an export key is named by its id and read through the
 * broker when the job runs. Neither a passphrase nor a key is ever returned.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */
class InstanceSetEncryption {

	/**
	 * The answer when the caller has no active organisation.
	 */
	public const NO_ORGANISATION = 'Choose an active organisation first: encryption keys belong to an organisation.';

	/**
	 * Constructor.
	 *
	 * @param ExportKeyService                  $keys         Passphrase stretching and export keys.
	 * @param OneUseJobKey                      $jobKeys      The one-use key a job resolves and deletes.
	 * @param ActiveOrganisationReaderInterface $organisation The caller's active organisation.
	 */
	public function __construct(
		private readonly ExportKeyService $keys,
		private readonly OneUseJobKey $jobKeys,
		private readonly ActiveOrganisationReaderInterface $organisation,
	) {
	}//end __construct()

	/**
	 * What a job may carry for the request's encryption block; null when the request asks for none.
	 *
	 * @param mixed                   $block      The request's `encryption` value.
	 * @param string                  $jobName    A name for the one-use key.
	 * @param string                  $uid        The administrator starting the job.
	 * @param EncryptedSetHeader|null $fileHeader A load's file header, whose salt the passphrase is stretched with.
	 *
	 * @return array<string, string>|null The job's encryption entry.
	 *
	 * @throws InvalidArgumentException When the block is malformed, the passphrase too short or no organisation is active.
	 * @throws EncryptedSetException    When a load's header cannot take a passphrase.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function forJob(mixed $block, string $jobName, string $uid, ?EncryptedSetHeader $fileHeader=null): ?array {
		if (in_array($block, [null, '', []], true) === true) {
			return null;
		}

		$mode         = self::modeOf(block: $block);
		$organisation = $this->activeOrganisation();
		if ($mode === 'key') {
			return $this->keyEntry(block: $block, fileHeader: $fileHeader) + ['organisation' => $organisation];
		}

		$request = new JobKeyRequest(jobName: $jobName, uid: $uid, organisation: $organisation);

		return $this->passphraseEntry(entry: $request, stretch: $this->stretchOf(block: $block, fileHeader: $fileHeader));
	}//end forJob()

	/**
	 * Run work with the key and header a job's entry names; a one-use key is deleted afterwards.
	 *
	 * @param array<string, string>   $entry      The job's encryption entry.
	 * @param EncryptedSetHeader|null $fileHeader The header read from a file being loaded, or null when writing.
	 * @param callable                $work       fn(string $key, EncryptedSetHeader $header): mixed.
	 *
	 * @return mixed What the work returns.
	 *
	 * @throws EncryptedSetException When an export key does not match the file's fingerprint.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function withKey(array $entry, ?EncryptedSetHeader $fileHeader, callable $work): mixed {
		$organisation = (string)($entry['organisation'] ?? '');
		if (($entry['mode'] ?? null) === 'key') {
			$key = $this->keys->use(keyId: (string)($entry['keyId'] ?? ''), organisation: $organisation);

			return $work($key, self::keyHeader(key: $key, fileHeader: $fileHeader));
		}

		$header = ($fileHeader ?? self::headerFromText(text: (string)($entry['header'] ?? '')));

		return $this->jobKeys->withKey(
			credentialId: (string)($entry['credential'] ?? ''),
			organisation: $organisation,
			work: static fn (string $key): mixed => $work($key, $header)
		);
	}//end withKey()

	/**
	 * The caller's active organisation.
	 *
	 * @return string The organisation's uuid.
	 *
	 * @throws InvalidArgumentException When no organisation is active.
	 */
	private function activeOrganisation(): string {
		$organisation = $this->organisation->activeOrganisationUuid();
		if (empty($organisation) === true) {
			throw new InvalidArgumentException(self::NO_ORGANISATION);
		}

		return (string)$organisation;
	}//end activeOrganisation()

	/**
	 * The header an export key works with: the file's, or a new one for the key, and only when it names that key.
	 *
	 * @param string                  $key        The export key.
	 * @param EncryptedSetHeader|null $fileHeader The header read from a file being loaded, or null when writing.
	 *
	 * @return EncryptedSetHeader The header.
	 *
	 * @throws EncryptedSetException When the header is not for this key.
	 */
	private static function keyHeader(string $key, ?EncryptedSetHeader $fileHeader): EncryptedSetHeader {
		$header = ($fileHeader ?? EncryptedSetHeader::forKey(key: $key));
		if ($header->usesKey() === false || $header->fields['keyFingerprint'] !== EncryptedSetHeader::fingerprint(key: $key)) {
			throw new EncryptedSetException();
		}

		return $header;
	}//end keyHeader()

	/**
	 * Write a set encrypted to a file, with the key the job's entry names.
	 *
	 * @param string                $json  The set as JSON.
	 * @param array<string, string> $entry The job's encryption entry.
	 * @param string                $path  The file to write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function writeSet(string $json, array $entry, string $path): void {
		$plain = self::plainStream(json: $json);
		$file  = fopen($path, 'wb');
		try {
			$this->withKey(entry: $entry, fileHeader: null, work: self::writeWork(plain: $plain, file: $file));
		} catch (\Throwable $error) {
			fclose($file);
			unlink($path);
			throw $error;
		} finally {
			fclose($plain);
		}

		fclose($file);
	}//end writeSet()

	/**
	 * A rewound temporary stream holding the plain JSON.
	 *
	 * @param string $json The plain set.
	 *
	 * @return resource The stream.
	 */
	private static function plainStream(string $json) {
		$plain = fopen('php://temp', 'w+b');
		if ($plain === false) {
			throw new RuntimeException('Could not open a temporary stream.');
		}

		fwrite($plain, $json);
		rewind($plain);

		return $plain;
	}//end plainStream()

	/**
	 * The work that encrypts the plain stream into the file under a key and header.
	 *
	 * @param resource $plain The plain stream.
	 * @param resource $file  The encrypted file, open for writing.
	 *
	 * @return callable(string, EncryptedSetHeader): void
	 */
	private static function writeWork($plain, $file): callable {
		return static function (string $key, EncryptedSetHeader $header) use ($plain, $file): void {
			(new EncryptedSetWriter())->write(plain: $plain, encrypted: $file, key: $key, header: $header);
		};
	}//end writeWork()

	/**
	 * Read an encrypted set file as JSON text: verified to its final chunk first (D-4), then decrypted.
	 *
	 * @param string                $path  The file.
	 * @param array<string, string> $entry The job's encryption entry.
	 *
	 * @return string The set's JSON.
	 *
	 * @throws EncryptedSetException When the file was changed or the key is wrong; nothing is written then.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function readSet(string $path, array $entry): string {
		return $this->withKey(
			entry: $entry,
			fileHeader: $this->headerOf(path: $path),
			work: static function (string $key) use ($path): string {
				self::verifyFile(path: $path, key: $key);

				return self::decryptFile(path: $path, key: $key);
			}
		);
	}//end readSet()

	/**
	 * Verify every chunk of an encrypted file before any of it is decrypted.
	 *
	 * @param string $path The encrypted file.
	 * @param string $key  The set key.
	 *
	 * @return void
	 *
	 * @throws EncryptedSetException When the file does not verify under the key.
	 */
	private static function verifyFile(string $path, string $key): void {
		$reader = new EncryptedSetReader();
		$file   = fopen($path, 'rb');
		try {
			$reader->verify(encrypted: $file, key: $key, header: $reader->header(encrypted: $file));
		} finally {
			fclose($file);
		}
	}//end verifyFile()

	/**
	 * Decrypt an encrypted file into its plain JSON.
	 *
	 * @param string $path The encrypted file.
	 * @param string $key  The set key.
	 *
	 * @return string The plain set.
	 */
	private static function decryptFile(string $path, string $key): string {
		$reader = new EncryptedSetReader();
		$file   = fopen($path, 'rb');
		$plain  = fopen('php://temp', 'w+b');
		try {
			$reader->decrypt(encrypted: $file, plain: $plain, key: $key, header: $reader->header(encrypted: $file));
			rewind($plain);

			return (string)stream_get_contents($plain);
		} finally {
			fclose($file);
			fclose($plain);
		}
	}//end decryptFile()

	/**
	 * Whether a file starts with the encrypted set's magic.
	 *
	 * @param string $path The file.
	 *
	 * @return bool True for an encrypted set.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function isEncrypted(string $path): bool {
		if (is_file($path) === false || is_readable($path) === false) {
			return false;
		}

		$handle = fopen($path, 'rb');
		if ($handle === false) {
			return false;
		}

		$magic = fread($handle, strlen(EncryptedSetHeader::MAGIC));
		fclose($handle);

		return $magic === EncryptedSetHeader::MAGIC;
	}//end isEncrypted()

	/**
	 * The cleartext header of an encrypted set file.
	 *
	 * @param string $path The file.
	 *
	 * @return EncryptedSetHeader The header.
	 *
	 * @throws EncryptedSetException When the file has no readable header.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function headerOf(string $path): EncryptedSetHeader {
		$handle = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$handle = fopen($path, 'rb');
		}

		if ($handle === false) {
			throw new EncryptedSetException();
		}

		try {
			return EncryptedSetHeader::read(stream: $handle);
		} finally {
			fclose($handle);
		}
	}//end headerOf()

	/**
	 * The mode an encryption block names.
	 *
	 * @param mixed $block The request's block.
	 *
	 * @return string `passphrase` or `key`.
	 *
	 * @throws InvalidArgumentException When the block names neither.
	 */
	private static function modeOf(mixed $block): string {
		$mode = null;
		if (is_array($block) === true) {
			$mode = ($block['mode'] ?? null);
		}

		if ($mode !== 'passphrase' && $mode !== 'key') {
			throw new InvalidArgumentException('An encryption block names mode passphrase or key.');
		}

		return $mode;
	}//end modeOf()

	/**
	 * The entry for an export key: its id, checked against a load's fingerprint when the job runs.
	 *
	 * The caller adds the active organisation.
	 *
	 * @param array<string, mixed>    $block      The request's block.
	 * @param EncryptedSetHeader|null $fileHeader A load's file header.
	 *
	 * @return array{mode: string, keyId: string} The entry, without its organisation.
	 */
	private function keyEntry(array $block, ?EncryptedSetHeader $fileHeader): array {
		$keyId = ($block['keyId'] ?? null);
		if (is_string($keyId) === false || $keyId === '') {
			throw new InvalidArgumentException('An encryption block with mode key names a keyId.');
		}

		if ($fileHeader?->usesKey() === false) {
			throw new InvalidArgumentException('This set was encrypted with a passphrase.');
		}

		return ['mode' => 'key', 'keyId' => $keyId];
	}//end keyEntry()

	/**
	 * The passphrase of a block and the header it is stretched with: a load's own, else a new one.
	 *
	 * @param array<string, mixed>    $block      The request's block.
	 * @param EncryptedSetHeader|null $fileHeader A load's file header.
	 *
	 * @return array{passphrase: string, header: EncryptedSetHeader} What the key is stretched from.
	 */
	private function stretchOf(array $block, ?EncryptedSetHeader $fileHeader): array {
		return [
			'passphrase' => self::passphraseOf(block: $block, fileHeader: $fileHeader),
			'header'     => ($fileHeader ?? $this->keys->passphraseHeader()),
		];
	}//end stretchOf()

	/**
	 * The entry for a passphrase: stretched now, the key stored as a one-use job key.
	 *
	 * @param JobKeyRequest                                         $entry   Who starts which job, for which organisation.
	 * @param array{passphrase: string, header: EncryptedSetHeader} $stretch The passphrase and the header it is stretched with.
	 *
	 * @return array<string, string> The entry.
	 */
	private function passphraseEntry(JobKeyRequest $entry, #[\SensitiveParameter] array $stretch): array {
		$header = $stretch['header'];
		$key    = $this->keys->passphraseKey(passphrase: $stretch['passphrase'], header: $header);
		$credential = $this->jobKeys->store(jobName: $entry->jobName, key: $key, organisation: $entry->organisation, owner: $entry->uid);
		sodium_memzero($key);

		return [
			'mode'         => 'passphrase',
			'credential'   => $credential,
			'organisation' => $entry->organisation,
			'header'       => base64_encode($header->bytes),
		];
	}//end passphraseEntry()

	/**
	 * The passphrase of a passphrase block, refused for a set encrypted with an export key.
	 *
	 * @param array<string, mixed>    $block      The encryption block.
	 * @param EncryptedSetHeader|null $fileHeader The header of the set being read, null when writing.
	 *
	 * @return string The passphrase.
	 *
	 * @throws InvalidArgumentException When the block names no passphrase or the set uses a key.
	 */
	private static function passphraseOf(array $block, ?EncryptedSetHeader $fileHeader): string {
		$passphrase = ($block['passphrase'] ?? null);
		if (is_string($passphrase) === false) {
			throw new InvalidArgumentException('An encryption block with mode passphrase names a passphrase.');
		}

		if ($fileHeader?->usesKey() === true) {
			throw new InvalidArgumentException('This set was encrypted with an export key.');
		}

		return $passphrase;
	}//end passphraseOf()

	/**
	 * A header back from the text a job carries.
	 *
	 * @param string $text The base64 of the header's bytes.
	 *
	 * @return EncryptedSetHeader The header.
	 */
	private static function headerFromText(string $text): EncryptedSetHeader {
		$stream = fopen('php://memory', 'w+b');
		fwrite($stream, (string)base64_decode($text, true));
		rewind($stream);
		try {
			return EncryptedSetHeader::read(stream: $stream);
		} finally {
			fclose($stream);
		}
	}//end headerFromText()
}//end class
