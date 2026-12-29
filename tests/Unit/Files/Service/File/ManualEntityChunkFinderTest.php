<?php

/**
 * Unit tests for ManualEntityChunkFinder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Service\File\ChunkSearch;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityChunkFinder;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityChunkFinderTest extends TestCase {
	private function request(): ManualEntityRequest {
		return new ManualEntityRequest(fileId: 7, value: 'Jan', type: 'PERSON', actor: $this->createMock(IUser::class));
	}

	private function chunk(int $overlap, ?string $organisation): Chunk {
		$chunk = new Chunk();
		$chunk->setOverlapSize($overlap);
		$chunk->setOrganisation($organisation);
		return $chunk;
	}

	public function testAFileWithoutChunksIsRefusedAsNotExtracted(): void {
		$reader = $this->createMock(ChunkSourceReaderInterface::class);
		$reader->method('findBySource')->with('file', 7)->willReturn([]);
		$finder = new ManualEntityChunkFinder(chunkMapper: $reader, matcher: $this->createMock(ChunkTextMatcher::class));

		try {
			$finder->find(request: $this->request());
			$this->fail('Expected a ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
		}
	}

	public function testMatchesCarryTheChunkOrganisationAndUseTheChunkOverlap(): void {
		$reader = $this->createMock(ChunkSourceReaderInterface::class);
		$reader->method('findBySource')->willReturn([$this->chunk(overlap: 50, organisation: 'org-a')]);
		$matcher = $this->createMock(ChunkTextMatcher::class);
		$matcher->expects($this->once())->method('search')
			->with($this->callback(static fn (ChunkSearch $search): bool => $search->chunkOverlap === 50))
			->willReturn([['chunkId' => 1]]);

		$found = (new ManualEntityChunkFinder(chunkMapper: $reader, matcher: $matcher))->find(request: $this->request());

		$this->assertSame([['chunkId' => 1]], $found->matches);
		$this->assertSame('org-a', $found->organisation);
	}

	public function testAMissingOverlapFallsBackAndTheResolverPicksTheOrganisation(): void {
		$reader = $this->createMock(ChunkSourceReaderInterface::class);
		$reader->method('findBySource')->willReturn([$this->chunk(overlap: 0, organisation: 'org-a')]);
		$matcher = $this->createMock(ChunkTextMatcher::class);
		$matcher->method('search')
			->with($this->callback(static fn (ChunkSearch $search): bool => $search->chunkOverlap === 200))
			->willReturn([]);
		$resolver = $this->createMock(EntityOrganisationResolverInterface::class);
		$resolver->method('forSource')->with('org-a')->willReturn('org-b');

		$found = (new ManualEntityChunkFinder(chunkMapper: $reader, matcher: $matcher, entityOrganisation: $resolver))
			->find(request: $this->request());

		$this->assertSame('org-b', $found->organisation);
	}
}
