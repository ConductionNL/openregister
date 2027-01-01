<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of EncryptedSetFiles: the write closure encrypts a plain stream
 * into a file that read() turns back into the same text, the file holds no
 * plain text, and a wrong key or a changed byte is refused before anything is
 * decrypted.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetFiles;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EncryptedSetFiles::class)]
#[UsesClass(EncryptedSetException::class)]
#[UsesClass(EncryptedSetHeader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetWriter::class)]
final class EncryptedSetFilesTest extends TestCase {

	/**
	 * Files this test wrote.
	 *
	 * @var string[]
	 */
	private array $paths = [];

	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	/**
	 * Encrypt the text into a fresh file under the key and return its path.
	 *
	 * @param string $text The plain text.
	 * @param string $key  The 32-byte set key.
	 *
	 * @return string The encrypted file's path.
	 */
	private function written(string $text, string $key): string {
		$path = sys_get_temp_dir().'/orsetfiles-'.bin2hex(random_bytes(6)).'.bin';
		$this->paths[] = $path;
		$plain = fopen('php://temp', 'w+b');
		fwrite($plain, $text);
		rewind($plain);
		$file = fopen($path, 'wb');
		try {
			$work = (new EncryptedSetFiles())->writing($plain, $file);
			$work($key, EncryptedSetHeader::forKey($key));
		} finally {
			fclose($file);
			fclose($plain);
		}

		return $path;
	}//end written()

	public function testWhatIsWrittenReadsBackUnderTheSameKey(): void {
		$key = random_bytes(32);
		$text = json_encode(['objects' => [['title' => 'Vergunning'], ['title' => 'Melding']]]);

		$path = $this->written($text, $key);

		$this->assertStringNotContainsString('Vergunning', (string)file_get_contents($path));
		$this->assertStringStartsWith(EncryptedSetHeader::MAGIC, (string)file_get_contents($path));
		$this->assertSame($text, (new EncryptedSetFiles())->read($path, $key));
	}//end testWhatIsWrittenReadsBackUnderTheSameKey()

	public function testAnEmptySetRoundTrips(): void {
		$key = random_bytes(32);
		$path = $this->written('', $key);

		$this->assertSame('', (new EncryptedSetFiles())->read($path, $key));
	}//end testAnEmptySetRoundTrips()

	public function testAnotherKeyIsRefused(): void {
		$path = $this->written('{"a":1}', random_bytes(32));

		$this->expectException(EncryptedSetException::class);
		(new EncryptedSetFiles())->read($path, random_bytes(32));
	}//end testAnotherKeyIsRefused()

	public function testAChangedLastByteIsRefused(): void {
		$key = random_bytes(32);
		$path = $this->written(str_repeat('x', 5000), $key);
		$bytes = (string)file_get_contents($path);
		$last = strlen($bytes) - 1;
		$bytes[$last] = chr(ord($bytes[$last]) ^ 0x01);
		file_put_contents($path, $bytes);

		$this->expectException(EncryptedSetException::class);
		(new EncryptedSetFiles())->read($path, $key);
	}//end testAChangedLastByteIsRefused()
}//end class
