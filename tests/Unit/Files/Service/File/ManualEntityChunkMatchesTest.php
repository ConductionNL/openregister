<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manual-entity call is matched against the file's extracted chunks: a file
 * without chunks is refused as not extracted, a matcher failure is refused as a
 * regex compile failure, and a new entity belongs to the chunks' organisation
 * unless the organisation resolver names another.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ChunkSearch;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityChunkMatches;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ManualEntityChunkMatchesTest extends TestCase
{
    private function request(): ManualEntityRequest
    {
        return new ManualEntityRequest(fileId: 42, value: 'Maria Bakker', type: 'PERSON', actor: $this->createMock(IUser::class));
    }

    private function chunk(string $text, ?string $organisation = 'org-1', int $overlap = 0): Chunk
    {
        $chunk = new Chunk();
        $chunk->setId(7);
        $chunk->setOrganisation($organisation);
        $chunk->setTextContent($text);
        $chunk->setStartOffset(0);
        $chunk->setChunkIndex(0);
        $chunk->setOverlapSize($overlap);
        return $chunk;
    }

    private function reader(array $chunks): ChunkSourceReaderInterface
    {
        $reader = $this->createMock(ChunkSourceReaderInterface::class);
        $reader->expects($this->once())
            ->method('findBySource')
            ->with('file', 42)
            ->willReturn($chunks);
        return $reader;
    }

    public function testOfReadsTheChunkReaderFromTheCatalogueAndTheResolverFromTheContext(): void
    {
        $resolver = $this->createMock(EntityOrganisationResolverInterface::class);
        $resolver->expects($this->once())->method('forSource')->with('org-1')->willReturn('org-3');
        $catalogue = new ManualEntityCatalogue(
            gdprEntityMapper: $this->createMock(GdprEntityMapperInterface::class),
            entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
            chunkMapper: $this->reader([$this->chunk('Het dossier van Maria Bakker is compleet.')])
        );
        $context = new ManualEntityContext(logger: $this->createMock(LoggerInterface::class), entityOrganisation: $resolver);

        $found = ManualEntityChunkMatches::of(catalogue: $catalogue, context: $context)->match($this->request());

        $this->assertSame('org-3', $found->organisation);
        $this->assertCount(1, $found->matches);
        $this->assertSame(16, $found->matches[0]['positionStart']);
    }

    public function testAFileWithoutChunksIsRefusedAsNotExtracted(): void
    {
        $matches = new ManualEntityChunkMatches(chunkMapper: $this->reader([]), matcher: new ChunkTextMatcher(), entityOrganisation: null);

        try {
            $matches->match($this->request());
            $this->fail('A file without chunks must be refused.');
        } catch (ManualEntityException $e) {
            $this->assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
            $this->assertStringContainsString('File 42', $e->getMessage());
        }
    }

    public function testTheMatchesAndTheChunksOrganisationAreReturned(): void
    {
        $chunks  = [$this->chunk('Het dossier van Maria Bakker is compleet.')];
        $matches = new ManualEntityChunkMatches(chunkMapper: $this->reader($chunks), matcher: new ChunkTextMatcher(), entityOrganisation: null);

        $found = $matches->match($this->request());

        $this->assertSame('org-1', $found->organisation);
        $this->assertCount(1, $found->matches);
        $this->assertSame(7, $found->matches[0]['chunkId']);
        $this->assertSame(16, $found->matches[0]['positionStart']);
        $this->assertSame(28, $found->matches[0]['positionEnd']);
    }

    public function testTheOrganisationResolverNamesTheEntitysOrganisation(): void
    {
        $resolver = $this->createMock(EntityOrganisationResolverInterface::class);
        $resolver->expects($this->once())->method('forSource')->with('org-1')->willReturn('org-2');

        $matches = new ManualEntityChunkMatches(
            chunkMapper: $this->reader([$this->chunk('Geen treffer hier.')]),
            matcher: new ChunkTextMatcher(),
            entityOrganisation: $resolver
        );

        $found = $matches->match($this->request());

        $this->assertSame('org-2', $found->organisation);
        $this->assertSame([], $found->matches);
    }

    public function testTheChunksOwnOverlapIsPassedAndTheFallbackOnlyWithoutOne(): void
    {
        $overlaps = [];
        $matcher  = $this->createMock(ChunkTextMatcher::class);
        $matcher->method('search')->willReturnCallback(static function (ChunkSearch $search) use (&$overlaps): array {
            $overlaps[] = $search->chunkOverlap;
            return [];
        });

        (new ManualEntityChunkMatches(chunkMapper: $this->reader([$this->chunk('a', overlap: 50)]), matcher: $matcher, entityOrganisation: null))
            ->match($this->request());
        (new ManualEntityChunkMatches(chunkMapper: $this->reader([$this->chunk('a', overlap: 0)]), matcher: $matcher, entityOrganisation: null))
            ->match($this->request());

        $this->assertSame([50, 200], $overlaps);
    }

    public function testAMatcherFailureIsRefusedAsARegexCompileFailure(): void
    {
        $cause   = new ChunkMatcherException(ChunkMatcherException::REASON_VALUE_TOO_LONG, 'too long');
        $matcher = $this->createMock(ChunkTextMatcher::class);
        $matcher->method('search')->willThrowException($cause);

        $matches = new ManualEntityChunkMatches(chunkMapper: $this->reader([$this->chunk('a')]), matcher: $matcher, entityOrganisation: null);

        try {
            $matches->match($this->request());
            $this->fail('A matcher failure must be refused.');
        } catch (ManualEntityException $e) {
            $this->assertSame(ManualEntityException::REASON_REGEX_COMPILE_FAILURE, $e->getReason());
            $this->assertSame('too long', $e->getMessage());
            $this->assertSame($cause, $e->getPrevious());
        }
    }
}
