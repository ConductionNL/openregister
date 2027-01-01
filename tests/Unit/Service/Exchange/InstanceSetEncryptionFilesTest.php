<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of InstanceSetEncryption's file side in key mode: writeSet and
 * readSet round-trip a set, isEncrypted reads only the magic, headerOf refuses
 * a missing file, a failed write leaves no file behind, and a set read with
 * another key is refused.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Exchange\InstanceSetEncryption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetHeader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedSetWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Exchange\EncryptedChunkPuller::class)]
final class InstanceSetEncryptionFilesTest extends TestCase {

	/**
	 * Files this test wrote.
	 *
	 * @var string[]
	 */
	private array $paths = [];

	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	private function path(): string {
		$path = sys_get_temp_dir().'/orset-'.bin2hex(random_bytes(6)).'.json';
		$this->paths[] = $path;
		return $path;
	}//end path()

	/**
	 * Encryption whose export key service hands out the given key per keyId.
	 *
	 * @param array<string, string> $keys keyId => 32-byte key.
	 *
	 * @return InstanceSetEncryption
	 */
	private function encryption(array $keys): InstanceSetEncryption {
		$service = $this->createMock(ExportKeyService::class);
		$service->method('use')->willReturnCallback(static function (string $keyId, string $organisation) use ($keys): string {
			if (isset($keys[$keyId]) === false || $organisation !== 'org-1') {
				throw new RuntimeException('no such key');
			}

			return $keys[$keyId];
		});
		return new InstanceSetEncryption($service, $this->createMock(OneUseJobKey::class), $this->createMock(ActiveOrganisationReaderInterface::class));
	}//end encryption()

	private function entry(string $keyId): array {
		return ['mode' => 'key', 'keyId' => $keyId, 'organisation' => 'org-1'];
	}//end entry()

	public function testAKeySetRoundTrips(): void {
		$key = random_bytes(32);
		$encryption = $this->encryption(['k1' => $key]);
		$path = $this->path();
		$json = json_encode(['objects' => [['title' => 'Vergunning'], ['title' => 'Melding']]]);

		$encryption->writeSet($json, $this->entry('k1'), $path);

		$this->assertTrue($encryption->isEncrypted($path));
		$this->assertStringNotContainsString('Vergunning', (string)file_get_contents($path));
		$header = $encryption->headerOf($path);
		$this->assertTrue($header->usesKey());
		$this->assertSame(EncryptedSetHeader::fingerprint($key), $header->fields['keyFingerprint']);
		$this->assertSame($json, $encryption->readSet($path, $this->entry('k1')));
	}//end testAKeySetRoundTrips()

	public function testOnlyAFileStartingWithTheMagicIsEncrypted(): void {
		$encryption = $this->encryption([]);
		$plain = $this->path();
		file_put_contents($plain, '{"objects":[]}');
		$short = $this->path();
		file_put_contents($short, substr(EncryptedSetHeader::MAGIC, 0, 4));
		$magic = $this->path();
		file_put_contents($magic, EncryptedSetHeader::MAGIC.'rest');

		$this->assertFalse($encryption->isEncrypted($plain));
		$this->assertFalse($encryption->isEncrypted($short));
		$this->assertTrue($encryption->isEncrypted($magic));
		$this->assertFalse($encryption->isEncrypted($this->path()));
		$this->assertFalse($encryption->isEncrypted(sys_get_temp_dir()));
	}//end testOnlyAFileStartingWithTheMagicIsEncrypted()

	public function testAFileThatCannotBeOpenedIsNotEncrypted(): void {
		$magic = $this->path();
		file_put_contents($magic, EncryptedSetHeader::MAGIC.'rest');
		FunctionShadow::override('fopen', static function (array $args, callable $real) use ($magic): mixed {
			if ($args[0] === $magic) {
				return false;
			}

			return $real(...$args);
		});

		$this->assertFalse($this->encryption([])->isEncrypted($magic));
	}//end testAFileThatCannotBeOpenedIsNotEncrypted()

	public function testHeaderOfAMissingFileIsRefused(): void {
		$this->expectException(EncryptedSetException::class);
		$this->encryption([])->headerOf($this->path());
	}//end testHeaderOfAMissingFileIsRefused()

	public function testAFailedWriteLeavesNoFile(): void {
		$path = $this->path();
		try {
			$this->encryption([])->writeSet('{}', $this->entry('missing'), $path);
			$this->fail('Expected the key lookup to fail.');
		} catch (RuntimeException $e) {
			$this->assertSame('no such key', $e->getMessage());
		}

		$this->assertFileDoesNotExist($path);
	}//end testAFailedWriteLeavesNoFile()

	public function testASetReadWithAnotherKeyIsRefused(): void {
		$encryption = $this->encryption(['k1' => random_bytes(32), 'k2' => random_bytes(32)]);
		$path = $this->path();
		$encryption->writeSet('{"a":1}', $this->entry('k1'), $path);

		$this->expectException(EncryptedSetException::class);
		$encryption->readSet($path, $this->entry('k2'));
	}//end testASetReadWithAnotherKeyIsRefused()

	public function testAHeaderForAnotherKeyNeverReachesTheWork(): void {
		$k1 = random_bytes(32);
		$encryption = $this->encryption(['k1' => $k1, 'k2' => random_bytes(32)]);
		$this->assertSame('k1', $encryption->withKey($this->entry('k1'), EncryptedSetHeader::forKey($k1), static fn (string $key): string => 'k1'));

		$this->expectException(EncryptedSetException::class);
		$encryption->withKey($this->entry('k2'), EncryptedSetHeader::forKey($k1), function (): void {
			$this->fail('The work ran with a key the header does not name.');
		});
	}//end testAHeaderForAnotherKeyNeverReachesTheWork()
}//end class
