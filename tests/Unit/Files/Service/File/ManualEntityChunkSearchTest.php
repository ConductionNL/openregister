<?php

/**
 * Unit tests for ManualEntityChunkSearch: the matches in the file and the organisation of the entity.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\File\ChunkSearch;
use OCA\OpenRegister\Files\Service\File\ManualEntityChunkSearch;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ManualEntityChunkSearch
 */
final class ManualEntityChunkSearchTest extends TestCase {
	private ChunkSourceReaderInterface&MockObject $chunks;
	private ChunkTextMatcher&MockObject $matcher;

	protected function setUp(): void {
		parent::setUp();
		$this->chunks  = $this->createMock(ChunkSourceReaderInterface::class);
		$this->matcher = $this->createMock(ChunkTextMatcher::class);
	}//end setUp()

	private function search(?EntityOrganisationResolverInterface $organisations=null): ManualEntityChunkSearch {
		return new ManualEntityChunkSearch(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->createMock(GdprEntityMapperInterface::class),
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
				chunkMapper: $this->chunks,
				matcher: $this->matcher
			),
			context: new ManualEntityContext(logger: $this->createMock(LoggerInterface::class), entityOrganisation: $organisations)
		);
	}//end search()

	private function request(): ManualEntityRequest {
		return new ManualEntityRequest(fileId: 42, value: 'Jan', type: 'person', actor: $this->createMock(IUser::class));
	}//end request()

	private static function chunk(int $overlap, ?string $organisation): Chunk {
		$chunk = new Chunk();
		$chunk->setOverlapSize($overlap);
		$chunk->setOrganisation($organisation);

		return $chunk;
	}//end chunk()

	public function testAFileWithoutChunksIsNotExtracted(): void {
		$this->chunks->method('findBySource')->with('file', 42)->willReturn([]);
		$this->matcher->expects(self::never())->method('search');

		try {
			$this->search()->search(request: $this->request());
			self::fail('no ManualEntityException');
		} catch (ManualEntityException $e) {
			self::assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
		}
	}//end testAFileWithoutChunksIsNotExtracted()

	public function testTheMatchesAndTheChunksOrganisationComeBack(): void {
		$chunks = [self::chunk(overlap: 50, organisation: 'org-1')];
		$this->chunks->method('findBySource')->willReturn($chunks);
		$matches = [['chunkId' => 1, 'positionStart' => 0, 'positionEnd' => 3, 'context' => 'Jan']];
		$this->matcher->expects(self::once())->method('search')->with(
			self::callback(static fn (ChunkSearch $search): bool => $search->chunkOverlap === 50 && $search->chunks === $chunks)
		)->willReturn($matches);

		$found = $this->search()->search(request: $this->request());

		self::assertSame($matches, $found->matches);
		self::assertSame('org-1', $found->organisation);
	}//end testTheMatchesAndTheChunksOrganisationComeBack()

	public function testChunksWithoutAnOverlapAreSearchedWithTheFallbackOverlap(): void {
		$this->chunks->method('findBySource')->willReturn([self::chunk(overlap: 0, organisation: null)]);
		$this->matcher->expects(self::once())->method('search')->with(
			self::callback(static fn (ChunkSearch $search): bool => $search->chunkOverlap === 200)
		)->willReturn([]);

		$this->search()->search(request: $this->request());
	}//end testChunksWithoutAnOverlapAreSearchedWithTheFallbackOverlap()

	public function testAWiredResolverMapsTheSourceOrganisation(): void {
		$this->chunks->method('findBySource')->willReturn([self::chunk(overlap: 10, organisation: 'source-org')]);
		$this->matcher->method('search')->willReturn([]);
		$organisations = $this->createMock(EntityOrganisationResolverInterface::class);
		$organisations->method('forSource')->with('source-org')->willReturn('entity-org');

		self::assertSame('entity-org', $this->search(organisations: $organisations)->search(request: $this->request())->organisation);
	}//end testAWiredResolverMapsTheSourceOrganisation()

	public function testAMatcherRefusalIsARegexCompileFailure(): void {
		$this->chunks->method('findBySource')->willReturn([self::chunk(overlap: 10, organisation: null)]);
		$cause = new ChunkMatcherException(reason: ChunkMatcherException::REASON_VALUE_TOO_LONG, message: 'too long');
		$this->matcher->method('search')->willThrowException($cause);

		try {
			$this->search()->search(request: $this->request());
			self::fail('no ManualEntityException');
		} catch (ManualEntityException $e) {
			self::assertSame(ManualEntityException::REASON_REGEX_COMPILE_FAILURE, $e->getReason());
			self::assertSame('too long', $e->getMessage());
			self::assertSame($cause, $e->getPrevious());
		}
	}//end testAMatcherRefusalIsARegexCompileFailure()
}//end class
