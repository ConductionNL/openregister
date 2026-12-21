<?php

/**
 * OpenRegister EncryptedSetFiles
 *
 * Writes and reads an encrypted instance set file under a known key.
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

/**
 * The file side of an encrypted set once the key is known (design D-4).
 *
 * A read verifies every chunk before any of it is decrypted, so a changed
 * file or a wrong key yields nothing.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */
final class EncryptedSetFiles {

	/**
	 * Encrypt a plain stream into an open file under a key and header.
	 *
	 * @param resource           $plain  The plain stream.
	 * @param resource           $file   The encrypted file, open for writing.
	 * @param string             $key    The set key.
	 * @param EncryptedSetHeader $header The file's header.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function write($plain, $file, string $key, EncryptedSetHeader $header): void {
		(new EncryptedSetWriter())->write(plain: $plain, encrypted: $file, key: $key, header: $header);
	}//end write()

	/**
	 * Read an encrypted file as plain text: verified to its final chunk first, then decrypted.
	 *
	 * @param string $path The encrypted file.
	 * @param string $key  The set key.
	 *
	 * @return string The plain set.
	 *
	 * @throws EncryptedSetException When the file does not verify under the key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function read(string $path, string $key): string {
		$this->verify(path: $path, key: $key);

		return $this->decrypt(path: $path, key: $key);
	}//end read()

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
	private function verify(string $path, string $key): void {
		$reader = new EncryptedSetReader();
		$file   = fopen($path, 'rb');
		try {
			$reader->verify(encrypted: $file, key: $key, header: $reader->header(encrypted: $file));
		} finally {
			fclose($file);
		}
	}//end verify()

	/**
	 * Decrypt an encrypted file into its plain text.
	 *
	 * @param string $path The encrypted file.
	 * @param string $key  The set key.
	 *
	 * @return string The plain set.
	 */
	private function decrypt(string $path, string $key): string {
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
	}//end decrypt()
}//end class
