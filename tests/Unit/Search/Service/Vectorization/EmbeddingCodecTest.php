<?php

/**
 * EmbeddingCodec: JSON written, JSON and legacy serialized read (#14265).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization;

use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec;
use PHPUnit\Framework\TestCase;

/**
 * The stored embedding format.
 */
class EmbeddingCodecTest extends TestCase {

	/**
	 * An embedding is stored as a JSON array of floats.
	 *
	 * @return void
	 */
	public function testEncodeWritesAJsonArrayOfFloats(): void {
		$this->assertSame('[0.5,-1.0,2.25,3.0]', EmbeddingCodec::encode(embedding: [0.5, -1, 2.25, '3']));
		$this->assertSame('[]', EmbeddingCodec::encode(embedding: []));
	}//end testEncodeWritesAJsonArrayOfFloats()

	/**
	 * JSON round-trips, also from a stream (PostgreSQL BLOB).
	 *
	 * @return void
	 */
	public function testDecodeReadsJsonFromAStringOrAStream(): void {
		$this->assertSame([0.5, -1.0, 2.25], EmbeddingCodec::decode(stored: EmbeddingCodec::encode(embedding: [0.5, -1.0, 2.25])));

		$stream = fopen('php://memory', 'r+');
		fwrite($stream, '[1.0,0.0]');
		rewind($stream);
		$this->assertSame([1.0, 0.0], EmbeddingCodec::decode(stored: $stream));
	}//end testDecodeReadsJsonFromAStringOrAStream()

	/**
	 * Legacy rows (PHP-serialized) are still read and recognised.
	 *
	 * @return void
	 */
	public function testDecodeStillReadsTheLegacySerializedFormat(): void {
		$legacy = serialize([0.1, 0.2]);
		$this->assertSame([0.1, 0.2], EmbeddingCodec::decode(stored: $legacy));
		$this->assertTrue(EmbeddingCodec::isLegacyValue(stored: $legacy));
		$this->assertFalse(EmbeddingCodec::isLegacyValue(stored: '[0.1,0.2]'));
	}//end testDecodeStillReadsTheLegacySerializedFormat()

	/**
	 * Values holding no embedding decode to null; no object is ever created.
	 *
	 * @return void
	 */
	public function testDecodeRefusesWhatIsNoEmbedding(): void {
		$this->assertNull(EmbeddingCodec::decode(stored: 'garbage'));
		$this->assertNull(EmbeddingCodec::decode(stored: '[broken'));
		$this->assertNull(EmbeddingCodec::decode(stored: null));
		$this->assertNull(EmbeddingCodec::decode(stored: 42));
		$this->assertNull(EmbeddingCodec::decode(stored: serialize('not-an-array')));
		$this->assertNull(EmbeddingCodec::decode(stored: 'a:1:{broken'));

		$withObject = EmbeddingCodec::decode(stored: serialize([new \ArrayObject([1])]));
		$this->assertInstanceOf(\__PHP_Incomplete_Class::class, $withObject[0]);
	}//end testDecodeRefusesWhatIsNoEmbedding()
}//end class
