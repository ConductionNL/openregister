<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manual-entity call leaves an `entity_create` row only when it inserted a
 * new catalogue entry, and an `entity_relations_batch_create` row every time,
 * both stamped with the actor and one shared time.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityAuditRowsTest extends TestCase
{
    /** @var list<AuditTrail> */
    private array $inserted = [];

    /** @var ManualEntityAuditRows */
    private ManualEntityAuditRows $rows;

    protected function setUp(): void
    {
        $mapper = $this->createMock(AuditRowInsertInterface::class);
        $mapper->method('insert')->willReturnCallback(function (AuditTrail $row): AuditTrail {
            $this->inserted[] = $row;
            return $row;
        });
        $this->rows = new ManualEntityAuditRows(auditTrailMapper: $mapper);
    }

    private function request(): ManualEntityRequest
    {
        $actor = $this->createMock(IUser::class);
        $actor->method('getUID')->willReturn('ines');

        return new ManualEntityRequest(fileId: 42, value: 'Maria Bakker', type: 'PERSON', actor: $actor);
    }

    private function manualResult(bool $entityWasNew, int $skipped): ManualEntityResult
    {
        $entity = new GdprEntity();
        $entity->setId(7);
        $entity->setCategory('personal_data');

        $relations = [];
        foreach ([11, 12] as $id) {
            $relation = new EntityRelation();
            $relation->setId($id);
            $relations[] = $relation;
        }

        return new ManualEntityResult(entity: $entity, entityWasNew: $entityWasNew, relations: $relations, matchesSkipped: $skipped);
    }

    public function testANewEntityLeavesACreateRowAndABatchRow(): void
    {
        $this->rows->write($this->request(), $this->manualResult(true, 1));

        $this->assertCount(2, $this->inserted);
        [$create, $batch] = $this->inserted;

        $this->assertSame('entity_create', $create->getAction());
        $this->assertSame(
            [
                'subjectType' => 'openregister_entities',
                'subjectId'   => 7,
                'fields'      => ['value' => 'Maria Bakker', 'type' => 'PERSON', 'category' => 'personal_data'],
            ],
            $create->getChanged()
        );

        $this->assertSame('entity_relations_batch_create', $batch->getAction());
        $this->assertSame(
            [
                'subjectType' => 'openregister_files',
                'subjectId'   => 42,
                'fields'      => [
                    'value'           => 'Maria Bakker',
                    'type'            => 'PERSON',
                    'fileId'          => 42,
                    'detectionMethod' => DetectionMethod::MANUAL,
                    'matchCount'      => 3,
                    'matchesSkipped'  => 1,
                    'relationIds'     => [11, 12],
                ],
            ],
            $batch->getChanged()
        );
    }

    public function testAReusedEntityLeavesOnlyTheBatchRow(): void
    {
        $this->rows->write($this->request(), $this->manualResult(false, 0));

        $this->assertCount(1, $this->inserted);
        $this->assertSame('entity_relations_batch_create', $this->inserted[0]->getAction());
        $this->assertSame(2, $this->inserted[0]->getChanged()['fields']['matchCount']);
    }

    public function testEveryRowCarriesTheActorAFreshUuidAndOneSharedTime(): void
    {
        $this->rows->write($this->request(), $this->manualResult(true, 0));

        [$create, $batch] = $this->inserted;
        $this->assertSame('ines', $create->getUser());
        $this->assertSame('ines', $batch->getUser());
        $this->assertNull($batch->getUserName());
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$create->getUuid());
        $this->assertNotSame($create->getUuid(), $batch->getUuid());
        $this->assertSame($create->getCreated(), $batch->getCreated());
    }
}
