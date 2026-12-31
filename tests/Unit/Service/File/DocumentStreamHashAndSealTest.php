<?php

/**
 * Direct tests of DocumentStreamHash::sha256() and PublishedDigestTrail::sealOf().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Kernel\Contracts\ObjectAuditSealInterface;
use OCA\OpenRegister\Service\File\DocumentStreamHash;
use OCA\OpenRegister\Service\File\PublishedDigestTrail;
use OCP\FilesMetadata\IFilesMetadataManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStreamHash::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\PublishedDigestTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DocumentStreamHashAndSealTest extends TestCase {

	/**
	 * The stream's bytes are hashed and the stream is closed.
	 *
	 * @return void
	 */
	public function testHashesTheStreamAndClosesIt(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'Besluit op bezwaar, 6 december 2026');
		rewind($stream);

		$this->assertSame(hash('sha256', 'Besluit op bezwaar, 6 december 2026'), DocumentStreamHash::sha256($stream));
		$this->assertFalse(is_resource($stream));
	}

	/**
	 * Something that is not a stream cannot be read.
	 *
	 * @return void
	 */
	public function testANonStreamIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the bytes cannot be read');

		DocumentStreamHash::sha256(false);
	}
	/**
	 * The trail over a seal that answers the given chain hashes.
	 *
	 * @param array{hash: string, previousHash: string|null}|null $hashes The hashes, null when the line is not found.
	 * @param int                                                 $reads  How often the chain should be read.
	 *
	 * @return PublishedDigestTrail
	 */
	private function trail(?array $hashes, int $reads): PublishedDigestTrail {
		$seal = $this->createMock(ObjectAuditSealInterface::class);
		$seal->expects($this->exactly($reads))->method('chainHashesOf')->with('line-1')->willReturn($hashes);

		return new PublishedDigestTrail(auditSeal: $seal, metadataManager: $this->createMock(IFilesMetadataManager::class));
	}

	/**
	 * A digest's seal: its audit line with that line's hash and the one before it.
	 *
	 * @return void
	 */
	public function testSealOfReadsTheChainHashesOfItsLine(): void {
		$record = new FileDigest();
		$record->setAuditTrailUuid('line-1');

		$this->assertSame(
			['uuid' => 'line-1', 'hash' => 'abc', 'previousHash' => 'xyz'],
			$this->trail(hashes: ['hash' => 'abc', 'previousHash' => 'xyz'], reads: 1)->sealOf($record)
		);
	}

	/**
	 * A line the chain does not know, or no line at all, gives the uuid without hashes.
	 *
	 * @return void
	 */
	public function testSealOfWithoutAKnownLineHasNoHashes(): void {
		$known = new FileDigest();
		$known->setAuditTrailUuid('line-1');
		$this->assertSame(['uuid' => 'line-1', 'hash' => null, 'previousHash' => null], $this->trail(hashes: null, reads: 1)->sealOf($known));

		$none = new FileDigest();
		$this->assertSame(['uuid' => null, 'hash' => null, 'previousHash' => null], $this->trail(hashes: null, reads: 0)->sealOf($none));

		$blank = new FileDigest();
		$blank->setAuditTrailUuid('');
		$this->assertSame(['uuid' => '', 'hash' => null, 'previousHash' => null], $this->trail(hashes: null, reads: 0)->sealOf($blank));
	}
}
