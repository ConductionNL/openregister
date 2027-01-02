<?php

/**
 * Tests for DocumentStreamHash: a stream's SHA-256, read to its end and closed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/register-document-store/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentStreamHash;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The hash of a document's bytes.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStreamHash::class)]
class DocumentStreamHashTest extends TestCase {

	/**
	 * The hash is the SHA-256 of every byte, also past the stream's current read chunk, and the stream is closed.
	 *
	 * @return void
	 */
	public function testTheHashCoversTheWholeStreamAndClosesIt(): void {
		$bytes  = str_repeat(string: "zaakdossier\n", times: 10000);
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, $bytes);
		rewind($stream);

		$this->assertSame(expected: hash(algo: 'sha256', data: $bytes), actual: DocumentStreamHash::sha256($stream));
		$this->assertFalse(condition: is_resource($stream), message: 'the stream is closed after hashing');
	}//end testTheHashCoversTheWholeStreamAndClosesIt()

	/**
	 * An empty stream hashes to the SHA-256 of no bytes.
	 *
	 * @return void
	 */
	public function testAnEmptyStreamHashesToTheEmptyDigest(): void {
		$stream = fopen('php://memory', 'r');

		$this->assertSame(
			expected: 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
			actual: DocumentStreamHash::sha256($stream)
		);
	}//end testAnEmptyStreamHashesToTheEmptyDigest()

	/**
	 * A stream that could not be opened is refused.
	 *
	 * @return void
	 */
	public function testAStreamThatCouldNotBeOpenedIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'the bytes cannot be read');

		DocumentStreamHash::sha256(false);
	}//end testAStreamThatCouldNotBeOpenedIsRefused()
}//end class
