<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for eleven run and value carriers that were only reached
 * through the services building them: each keeps what it is given, the
 * mutable ones start empty and take what a step writes, and the ones that
 * derive something in their constructor (a bound pattern parameter, a file
 * id, a schema manager, a VTODO scope, a facet's table) derive it from their
 * input.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableHit;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafRun;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\MagicMapper\TermsFacetTable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\File\FileMetadataEdit;
use OCA\OpenRegister\Files\Service\TextExtraction\SlideWalk;
use OCA\OpenRegister\Service\Consumer\ClaimValidationRun;
use OCA\OpenRegister\Service\Dbal\SourceIntrospection;
use OCA\OpenRegister\Service\Dmn\DecisionTableColumns;
use OCA\OpenRegister\Service\Dmn\TableValidationRun;
use OCA\OpenRegister\Service\File\ObjectFileLookup;
use OCA\OpenRegister\Service\Interaction\SubResourceWindow;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use OCA\OpenRegister\Service\ObjectSource\VtodoSelection;
use OCA\OpenRegister\Service\Rbac\ShareGrantRun;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\Folder;
use OCP\Share\IManager;
use PHPUnit\Framework\TestCase;

class RunCarriersDirectTest extends TestCase
{
    private function register(int $id): Register
    {
        $register = new Register();
        $register->setId($id);
        return $register;
    }

    private function schema(int $id): Schema
    {
        $schema = new Schema();
        $schema->setId($id);
        return $schema;
    }

    public function testACrossTableHitKeepsItsIdentifierAndStartsAsAnUnloadedScopedLookup(): void
    {
        $hit = new MagicCrossTableHit('6f1e0c2a-5b3d-4c1e-9a7f-1e2d3c4b5a69');

        self::assertSame('6f1e0c2a-5b3d-4c1e-9a7f-1e2d3c4b5a69', $hit->identifier);
        self::assertSame(['', 0, [], 0, 0], [$hit->tableName, $hit->id, $hit->row, $hit->registerId, $hit->schemaId]);
        self::assertNull($hit->register);
        self::assertNull($hit->schema);
        self::assertSame([false, true, true], [$hit->includeDeleted, $hit->rbac, $hit->multitenancy]);

        $register           = $this->register(3);
        $schema             = $this->schema(8);
        $hit->tableName      = 'openregister_table_3_8';
        $hit->id             = 41;
        $hit->row            = ['_id' => 41, 'title' => 'Melding'];
        $hit->registerId     = '3';
        $hit->schemaId       = 8;
        $hit->register       = $register;
        $hit->schema         = $schema;
        $hit->includeDeleted = true;
        $hit->rbac           = false;
        $hit->multitenancy   = false;

        self::assertSame(['openregister_table_3_8', 41, '3', 8], [$hit->tableName, $hit->id, $hit->registerId, $hit->schemaId]);
        self::assertSame(['_id' => 41, 'title' => 'Melding'], $hit->row);
        self::assertSame([$register, $schema], [$hit->register, $hit->schema]);
        self::assertSame([true, false, false], [$hit->includeDeleted, $hit->rbac, $hit->multitenancy]);

        self::assertSame(17, (new MagicCrossTableHit(17))->identifier);
    }

    public function testATermsFacetTakesItsTableFromTheFacetTableAndTellsMetadataFromProperties(): void
    {
        $register = $this->register(2);
        $schema   = $this->schema(5);
        $table    = new TermsFacetTable('openregister_table_2_5', ['status' => 'open'], $register, $schema);

        $metadata = $table->forMetadataField('_owner');
        $property = $table->forPropertyField('status');

        foreach ([$metadata, $property] as $facet) {
            self::assertSame('openregister_table_2_5', $facet->tableName);
            self::assertSame(['status' => 'open'], $facet->baseQuery);
            self::assertSame($register, $facet->register);
            self::assertSame($schema, $facet->schema);
        }

        self::assertSame(['_owner', true], [$metadata->field, $metadata->isMetadata]);
        self::assertSame(['status', false], [$property->field, $property->isMetadata]);
    }

    public function testASearchLeafRunBindsTheTermsPatternOnceOnItsQueryBuilder(): void
    {
        $leaf = (new SearchLeafScope($this->schema(1), true))->term('%melding%', 'melding');

        $qb = $this->createMock(IQueryBuilder::class);
        $qb->expects(self::once())
            ->method('createNamedParameter')
            ->with('%melding%')
            ->willReturn(':dcValue7');

        $run = new SearchLeafRun($qb, $leaf);

        self::assertSame(':dcValue7', $run->patternParam);
        self::assertSame($qb, $run->qb);
        self::assertSame($leaf, $run->leaf);
    }

    public function testAVtodoSelectionBuildsItsScopeFromTheBindingAndTheConfig(): void
    {
        $binding = new SourcedObjectBinding($this->register(4), $this->schema(9));

        $defaults = VtodoSelection::fromConfig($binding, []);
        self::assertSame($binding, $defaults->binding);
        self::assertTrue($defaults->scope->admits(['registerId' => 4, 'schemaId' => 9]));
        self::assertFalse($defaults->scope->admits(['registerId' => 4, 'schemaId' => 10]));
        self::assertFalse($defaults->scope->admits(['registerId' => 5, 'schemaId' => 9]));

        $configured = VtodoSelection::fromConfig($binding, ['register' => '6', 'schemas' => ['11', 12]]);
        self::assertTrue($configured->scope->admits(['registerId' => 6, 'schemaId' => 11]));
        self::assertTrue($configured->scope->admits(['registerId' => 6, 'schemaId' => 12]));
        self::assertFalse($configured->scope->admits(['registerId' => 4, 'schemaId' => 9]));

        $unscoped = VtodoSelection::fromConfig($binding, ['unscoped' => true]);
        self::assertTrue($unscoped->scope->admits([]));
    }

    public function testASlideWalkKeepsTheRelationshipsAndStartsAtTheTopWithNothingCollected(): void
    {
        $walk = new SlideWalk(['rId2' => 'media/image1.png']);

        self::assertSame(['rId2' => 'media/image1.png'], $walk->relationships);
        self::assertSame([0, [], [], []], [$walk->depth, $walk->titles, $walk->body, $walk->images]);

        $walk->depth    = 2;
        $walk->titles[] = 'Planning';
        $walk->body[]   = 'Fase 1';
        $walk->images[] = 'media/image1.png';

        self::assertSame([2, ['Planning'], ['Fase 1'], ['media/image1.png']], [$walk->depth, $walk->titles, $walk->body, $walk->images]);
    }

    public function testAnObjectFileLookupKeepsTheObjectAndFileAndStartsWithoutAResolvedPath(): void
    {
        $object = new ObjectEntity();
        $lookup = new ObjectFileLookup($object, 'bijlage.pdf');

        self::assertSame($object, $lookup->object);
        self::assertSame('bijlage.pdf', $lookup->file);
        self::assertSame(['', '', ''], [$lookup->prefix, $lookup->filePath, $lookup->fileName]);
        self::assertNull($lookup->folder);

        $folder           = $this->createMock(Folder::class);
        $lookup->prefix   = 'Open Registers/';
        $lookup->filePath = 'Open Registers/obj/bijlage.pdf';
        $lookup->fileName = 'bijlage.pdf';
        $lookup->folder   = $folder;

        self::assertSame(
            ['Open Registers/', 'Open Registers/obj/bijlage.pdf', 'bijlage.pdf'],
            [$lookup->prefix, $lookup->filePath, $lookup->fileName]
        );
        self::assertSame($folder, $lookup->folder);
        self::assertSame(1234, (new ObjectFileLookup($object, 1234))->file);
    }

    public function testASourceIntrospectionAsksItsConnectionForTheSchemaManagerOnce(): void
    {
        $manager    = $this->createMock(AbstractSchemaManager::class);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('createSchemaManager')->willReturn($manager);

        $introspection = new SourceIntrospection($connection, 'source-7');

        self::assertSame($manager, $introspection->schemaManager);
        self::assertSame($connection, $introspection->connection);
        self::assertSame('source-7', $introspection->sourceId);
    }

    public function testAFileMetadataEditReadsTheFileIdFromItsEntryAsAnInteger(): void
    {
        $object = new ObjectEntity();
        $entry  = ['fileId' => '88', 'metadata' => ['label' => 'Besluit']];
        $edit   = new FileMetadataEdit($object, $entry);

        self::assertSame(88, $edit->fileId);
        self::assertSame($object, $edit->object);
        self::assertSame($entry, $edit->entry);
        self::assertSame([[], []], [$edit->current, $edit->diff]);

        $edit->current = ['label' => 'Concept'];
        $edit->diff    = ['label' => ['Concept', 'Besluit']];
        self::assertSame([['label' => 'Concept'], ['label' => ['Concept', 'Besluit']]], [$edit->current, $edit->diff]);
    }

    public function testASubResourceWindowKeepsItsDescriptorAndOptionalStart(): void
    {
        $since  = new DateTime('2026-12-01T00:00:00+00:00');
        $window = new SubResourceWindow(['type' => 'notes'], $since);

        self::assertSame(['type' => 'notes'], $window->descriptor);
        self::assertSame($since, $window->since);
        self::assertNull((new SubResourceWindow([], null))->since);
    }

    public function testAClaimValidationRunKeepsPayloadAndClockAndStartsWithoutTimes(): void
    {
        $now = new DateTime('2026-12-06T21:00:00+00:00');
        $run = new ClaimValidationRun(['sub' => 'consumer-1'], $now);

        self::assertSame(['sub' => 'consumer-1'], $run->payload);
        self::assertSame($now, $run->now);
        self::assertNull($run->iat);
        self::assertNull($run->exp);

        $run->iat = new DateTime('2026-12-06T20:55:00+00:00');
        $run->exp = new DateTime('2026-12-06T21:05:00+00:00');
        self::assertLessThan($run->exp, $run->iat);
    }

    public function testATableValidationRunStartsWithNoProblemsAndEmptyColumns(): void
    {
        $table = ['hitPolicy' => 'UNIQUE', 'rules' => []];
        $run   = new TableValidationRun($table);

        self::assertSame($table, $run->table);
        self::assertSame([[], ''], [$run->problems, $run->ruleId]);
        self::assertSame([[], 0], [$run->columns->inputs, $run->columns->outputCount]);

        $run->columns    = new DecisionTableColumns(['age'], 1);
        $run->ruleId     = 'rule-2';
        $run->problems[] = 'rule-2: 2 input entries for 1 input';
        self::assertSame([['age'], 1, 'rule-2'], [$run->columns->inputs, $run->columns->outputCount, $run->ruleId]);
        self::assertCount(1, $run->problems);
    }

    public function testAShareGrantRunKeepsManagerAndUserAndStartsWithNothingIssued(): void
    {
        $manager = $this->createMock(IManager::class);
        $run     = new ShareGrantRun($manager, 'alice');

        self::assertSame($manager, $run->manager);
        self::assertSame('alice', $run->userId);
        self::assertSame([0, [], [], false], [$run->shareType, $run->granted, $run->candidates, $run->issued]);

        $run->shareType  = 1;
        $run->candidates = ['group-a'];
        $run->granted    = ['group-a'];
        $run->issued     = true;
        self::assertSame([1, ['group-a'], ['group-a'], true], [$run->shareType, $run->granted, $run->candidates, $run->issued]);
    }
}
