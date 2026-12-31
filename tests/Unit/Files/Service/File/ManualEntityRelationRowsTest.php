<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manual entity inserts one relation row per match position that has none
 * yet, flagged as manual and anonymisable, and a marked person's rows carry the
 * capacity suggested from their own context.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\EntityPlacement;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use PHPUnit\Framework\TestCase;

class ManualEntityRelationRowsTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $insertedRows = [];

    private function mapper(int $existingAt): EntityRelationMapperInterface
    {
        $mapper = $this->createMock(EntityRelationMapperInterface::class);
        $mapper->method('existsForFileAtPosition')->willReturnCallback(
            static fn (int $fileId, EntityMention $mention): bool => $mention->positionStart === $existingAt
        );
        $mapper->method('insertBatch')->willReturnCallback(function (array $rows): array {
            $this->insertedRows = $rows;
            return array_map(static fn (): EntityRelation => new EntityRelation(), $rows);
        });

        return $mapper;
    }

    private function placement(string $type): EntityPlacement
    {
        $entity = new GdprEntity();
        $entity->setId(7);
        $entity->setType($type);
        $entity->setValue('Maria Bakker');

        return new EntityPlacement(fileId: 42, entity: $entity);
    }

    /**
     * @return list<array{chunkId: int, positionStart: int, positionEnd: int, context: string}>
     */
    private static function twoMatches(): array
    {
        return [
            ['chunkId' => 1, 'positionStart' => 10, 'positionEnd' => 22, 'context' => 'aanvrager Maria Bakker'],
            ['chunkId' => 1, 'positionStart' => 50, 'positionEnd' => 62, 'context' => 'gemachtigde Maria Bakker'],
        ];
    }

    public function testOneManualRowIsInsertedPerNewPositionAndExistingOnesAreSkipped(): void
    {
        $rows = new ManualEntityRelationRows(entityRelationMapper: $this->mapper(50), personCapacity: null);

        [$inserted, $skipped] = $rows->insertForMatches($this->placement('EMAIL'), self::twoMatches());

        $this->assertCount(1, $inserted);
        $this->assertSame(1, $skipped);
        $this->assertCount(1, $this->insertedRows);
        $row = $this->insertedRows[0];
        $this->assertSame(7, $row['entityId']);
        $this->assertSame(42, $row['fileId']);
        $this->assertSame(1, $row['chunkId']);
        $this->assertSame(10, $row['positionStart']);
        $this->assertSame(22, $row['positionEnd']);
        $this->assertSame('aanvrager Maria Bakker', $row['context']);
        $this->assertSame(DetectionMethod::MANUAL, $row['detectionMethod']);
        $this->assertSame('anonymisable', $row['role']);
        $this->assertSame(1.0, $row['confidence']);
        $this->assertFalse($row['anonymized']);
        $this->assertFalse($row['skipAnonymization']);
        $this->assertInstanceOf(\DateTime::class, $row['createdAt']);
    }

    public function testAMarkedPersonsRowsCarryTheCapacitySuggestedFromTheirContext(): void
    {
        $capacity = $this->createMock(PersonCapacity::class);
        $capacity->method('forBatch')->willReturn(
            static fn (string $value, string $context): array => ['suggestedCapacity' => $value . '|' . $context]
        );
        $rows = new ManualEntityRelationRows(entityRelationMapper: $this->mapper(-1), personCapacity: $capacity);

        $rows->insertForMatches($this->placement(EntityVocabulary::ENTITY_TYPE_PERSON), self::twoMatches());

        $this->assertSame('Maria Bakker|aanvrager Maria Bakker', $this->insertedRows[0]['suggestedCapacity']);
        $this->assertSame('Maria Bakker|gemachtigde Maria Bakker', $this->insertedRows[1]['suggestedCapacity']);
    }

    public function testAnotherTypeGetsNoCapacitySuggestion(): void
    {
        $capacity = $this->createMock(PersonCapacity::class);
        $capacity->expects($this->never())->method('forBatch');
        $rows = new ManualEntityRelationRows(entityRelationMapper: $this->mapper(-1), personCapacity: $capacity);

        $rows->insertForMatches($this->placement('EMAIL'), self::twoMatches());

        $this->assertArrayNotHasKey('suggestedCapacity', $this->insertedRows[0]);
    }
}
