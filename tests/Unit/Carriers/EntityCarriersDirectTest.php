<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of fourteen carriers around entities, contracts and
 * Talk services that tests only reached through their callers
 * (cache/or-indirect-only-remaining-2026-12-06T1040): each hands back the
 * very instance it was given, the nullable ones accept nothing, and the
 * inputs refuse a write.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use DOMDocument;
use Error;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolDefinition;
use OCA\OpenRegister\Repair\Support\SequenceMigrationRun;
use OCA\OpenRegister\Search\Service\Vectorization\VectorizedEntity;
use OCA\OpenRegister\Service\Case\CaseItemDeadline;
use OCA\OpenRegister\Service\Dbal\TableForeignKey;
use OCA\OpenRegister\Service\Edepot\InformatieobjectRun;
use OCA\OpenRegister\Service\ManifestProfile;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSourceChange;
use OCA\OpenRegister\Service\ObjectSource\TalkRoomViewer;
use OCA\OpenRegister\Service\Portal\DeliveryRequest;
use OCA\OpenRegister\Service\TalkLink\RoomPickerRun;
use OCA\OpenRegister\Service\TalkLink\RoomRefreshRun;
use OCA\OpenRegister\Service\Task\Authorization\TaskVerbAttempt;
use OCA\OpenRegister\Service\Task\TaskCalendarWrite;
use OCA\OpenRegister\Service\Vectorization\Strategies\VectorizationStrategyInterface;
use PHPUnit\Framework\TestCase;
use stdClass;

class EntityCarriersDirectTest extends TestCase
{
    public function testObjectEntityCarriers(): void
    {
        $old = new ObjectEntity();
        $new = new ObjectEntity();

        $created = new ObjectSourceChange('create', null, $new);
        $this->assertSame('create', $created->action);
        $this->assertNull($created->old);
        $this->assertSame($new, $created->new);
        $this->assertSame($old, (new ObjectSourceChange('update', $old, $new))->old);

        $profile = new ManifestProfile('admin', 'medewerker', $new);
        $this->assertSame(['admin', 'medewerker', $new], [$profile->userId, $profile->schemaSlug, $profile->profile]);

        $root = (new DOMDocument())->createElement('informatieobject');
        $run  = new InformatieobjectRun($root, $old, ['titel' => 'Besluit']);
        $this->assertSame([$root, $old, ['titel' => 'Besluit']], [$run->root, $run->object, $run->facts]);

        $this->expectException(Error::class);
        $created->action = 'delete';
    }

    public function testTaskCarriers(): void
    {
        $task  = new Task();
        $write = new TaskCalendarWrite($task, 7, 'BEGIN:VTODO', 'h-1');
        $this->assertSame([$task, 7, 'BEGIN:VTODO', 'h-1'], [$write->task, $write->calendarId, $write->rendered, $write->hash]);

        $contract = $this->createMock(TaskInterface::class);
        $attempt  = new TaskVerbAttempt('complete', $contract, 'admin');
        $this->assertSame(['complete', $contract, 'admin'], [$attempt->verb, $attempt->task, $attempt->uid]);

        $delivery = new DeliveryRequest($contract, 'reminder', ['subject' => 'Herinnering']);
        $this->assertSame([$contract, 'reminder', ['subject' => 'Herinnering']], [$delivery->task, $delivery->kind, $delivery->message]);

        $sequence = new TaskSequence();
        $migrate  = new SequenceMigrationRun($sequence, 'intake');
        $this->assertSame([$sequence, 'intake'], [$migrate->sequence, $migrate->chainName]);

        $item     = new CaseItem();
        $due      = new DateTimeImmutable('2026-12-21');
        $deadline = new CaseItemDeadline($item, 'decision', $due);
        $this->assertSame([$item, 'decision', $due], [$deadline->item, $deadline->purpose, $deadline->deadline]);
    }

    public function testTalkCarriersAcceptAMissingService(): void
    {
        $service = new stdClass();

        $picker = new RoomPickerRun('admin', 'team', $service);
        $this->assertSame(['admin', 'team', $service], [$picker->userUid, $picker->needle, $picker->participantService]);
        $blind = new RoomPickerRun('admin', null, null);
        $this->assertSame([null, null], [$blind->needle, $blind->participantService]);

        $viewer = new TalkRoomViewer('admin', null);
        $this->assertSame('admin', $viewer->userId);
        $this->assertNull($viewer->participantService);

        $refresh = new RoomRefreshRun($service, 'admin');
        $this->assertSame([$service, 'admin'], [$refresh->manager, $refresh->userUid]);
    }

    public function testSchemaAndStorageCarriers(): void
    {
        $schema = new Schema();
        $tool   = new DerivedToolDefinition($schema, 'zaak', 'list', ['limit' => 20]);
        $this->assertSame([$schema, 'zaak', 'list', ['limit' => 20]], [$tool->schema, $tool->slug, $tool->verb, $tool->verbConfig]);

        $constraint = new ForeignKeyConstraint(['register_id'], 'oc_openregister_registers', ['id'], 'fk_register');
        $foreignKey = new TableForeignKey('oc_openregister_schemas', $constraint);
        $this->assertSame('oc_openregister_schemas', $foreignKey->tableName);
        $this->assertSame($constraint, $foreignKey->constraint);

        $strategy   = $this->createMock(VectorizationStrategyInterface::class);
        $vectorized = new VectorizedEntity(['id' => 5], $strategy, 5);
        $this->assertSame([['id' => 5], $strategy, 5], [$vectorized->entity, $vectorized->strategy, $vectorized->entityId]);

        $this->expectException(Error::class);
        $tool->verb = 'get';
    }
}
