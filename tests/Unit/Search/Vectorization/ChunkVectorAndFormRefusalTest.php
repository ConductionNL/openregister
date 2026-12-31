<?php

/**
 * The stored vector built for one text chunk and its embedding, and the 422
 * refusal a form submit gets when its answers do not pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Vectorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Vectorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactory;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorSourceInterface;
use OCA\OpenRegister\Service\Form\FormPayloadFindings;
use OCA\OpenRegister\Service\Form\FormSubmitRefusals;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ChunkVectorFactory::forChunk and FormSubmitRefusals::payloadRefused.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactory::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\FormSubmitRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSubject::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorPayload::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorChunkPosition::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
class ChunkVectorAndFormRefusalTest extends TestCase {

	private function chunk(string $text, int $index=2, int $total=5): ChunkVectorSourceInterface {
		$source = $this->createMock(ChunkVectorSourceInterface::class);
		$source->method('sourceType')->willReturn('file');
		$source->method('sourceId')->willReturn(812);
		$source->method('chunkIndex')->willReturn($index);
		$source->method('totalChunks')->willReturn($total);
		$source->method('text')->willReturn($text);
		$source->method('startOffset')->willReturn(1000);
		$source->method('endOffset')->willReturn(1499);

		return $source;
	}//end chunk()

	public function testTheVectorCarriesSubjectEmbeddingPositionAndProvenance(): void {
		$vector = (new ChunkVectorFactory())->forChunk(
			$this->chunk('Het besluit is genomen.'),
			['embedding' => [0.1, 0.2], 'model' => 'text-embed', 'dimensions' => '2']
		);

		$this->assertSame('file', $vector->entityType);
		$this->assertSame('812', $vector->entityId);
		$this->assertSame([0.1, 0.2], $vector->embedding);
		$this->assertSame('text-embed', $vector->model);
		$this->assertSame(2, $vector->dimensions);
		$this->assertSame(2, $vector->chunkIndex);
		$this->assertSame(5, $vector->totalChunks);
		$this->assertSame('Het besluit is genomen.', $vector->chunkText);
		$this->assertSame(['source_id' => 812, 'start_offset' => 1000, 'end_offset' => 1499], $vector->metadata);
	}//end testTheVectorCarriesSubjectEmbeddingPositionAndProvenance()

	public function testTheStoredChunkTextIsCutAtFiveHundredBytes(): void {
		$vector = (new ChunkVectorFactory())->forChunk(
			$this->chunk(str_repeat('a', 499) . 'bc'),
			['embedding' => [], 'model' => 'm', 'dimensions' => 0]
		);

		$this->assertSame(str_repeat('a', 499) . 'b', $vector->chunkText);
	}//end testTheStoredChunkTextIsCutAtFiveHundredBytes()

	public function testAChunkWithoutATotalCountsAsOneOfOne(): void {
		$vector = (new ChunkVectorFactory())->forChunk($this->chunk('x', 0, 0), ['embedding' => [], 'model' => 'm', 'dimensions' => 0]);

		$this->assertSame(1, $vector->totalChunks);
		$this->assertSame(0, $vector->chunkIndex);
	}//end testAChunkWithoutATotalCountsAsOneOfOne()

	public function testARefusedPayloadIsA422WithItsFindingsAndATranslatedMessage(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')
			->with('The form was not accepted. Please check the answers marked below.')
			->willReturn('Het formulier is niet geaccepteerd.');
		$refusals = new FormSubmitRefusals($this->createMock(FormPayloadFindings::class), $l10n, $this->createMock(LoggerInterface::class));
		$findings = [['property' => 'email', 'code' => 'format', 'message' => 'Not an e-mail address']];

		$refused = $refusals->payloadRefused($findings);

		$this->assertSame(422, $refused->getStatus());
		$this->assertSame($findings, $refused->getFindings());
		$this->assertSame('Het formulier is niet geaccepteerd.', $refused->getMessage());
	}//end testARefusedPayloadIsA422WithItsFindingsAndATranslatedMessage()
}//end class
