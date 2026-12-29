<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the small carriers outside Service/ and Db/ that no test
 * named (AppHost, Contacts, Files, Mcp, Notification, Repair): each keeps
 * what it is given, the run counters start at zero, the toggle set starts
 * without declarations, the file-chunk entity registers its column table,
 * and the MCP CRUD schema offers exactly the five CRUD actions.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricFilter;
use OCA\OpenRegister\AppHost\Observability\Source\TableCount;
use OCA\OpenRegister\AppHost\Observability\Source\TableLabels;
use OCA\OpenRegister\AppHost\Service\PublishAttempt;
use OCA\OpenRegister\AppHost\Service\StoreDescriptor;
use OCA\OpenRegister\AppHost\Service\StoreListing;
use OCA\OpenRegister\AppHost\Service\ToggleChange;
use OCA\OpenRegister\AppHost\Service\ToggleSet;
use OCA\OpenRegister\Contacts\ContactMatches;
use OCA\OpenRegister\Contacts\ContactMenuRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\Chunk\ChunkFieldTypes;
use OCA\OpenRegister\Files\Service\File\FolderCreation;
use OCA\OpenRegister\Files\Service\File\NodeRename;
use OCA\OpenRegister\Files\Service\FileReferenceSearch;
use OCA\OpenRegister\Kernel\Contracts\ContactDetails;
use OCA\OpenRegister\Mcp\BuiltIn\CrudToolSchema;
use OCA\OpenRegister\Notification\NotificationPrepareRun;
use OCA\OpenRegister\Notifications\Service\Notification\HoldDecision;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsRun;
use OCP\Contacts\ContactsMenu\IEntry;
use OCP\Files\Node;
use OCP\IL10N;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

class AreaCarriersTest extends TestCase
{
    public function testObservabilitySourceCarriersKeepTheirParts(): void
    {
        $filter = new ObjectMetricFilter('status', '=', 'open');
        self::assertSame(['status', '=', 'open'], [$filter->field, $filter->operator, $filter->value]);

        $count = new TableCount('openregister_jobs', ['outcome' => 'failed']);
        self::assertSame('openregister_jobs', $count->table);
        self::assertSame(['outcome' => 'failed'], $count->filter);

        $labels = new TableLabels(['app'], ['app' => 'app_id'], ['app' => 'unknown']);
        self::assertSame(['app'], $labels->columns);
        self::assertSame(['app' => 'app_id'], $labels->map);
        self::assertSame(['app' => 'unknown'], $labels->defaults);
    }

    public function testToggleCarriersStartEmptyAndKeepBeforeAndAfter(): void
    {
        $set = new ToggleSet('petstore');
        self::assertSame('petstore', $set->app);
        self::assertSame([], $set->declarations);
        self::assertSame(['map' => []], (new ToggleSet('petstore', ['map' => []]))->declarations);

        $change = new ToggleChange(['map' => false], ['map' => true]);
        self::assertSame(['map' => false], $change->before);
        self::assertSame(['map' => true], $change->after);
    }

    public function testPublishAttemptKeepsTheDescriptorAndSlug(): void
    {
        $descriptor = new StoreDescriptor(new StoreListing('openbuild', 'application-template', 'openbuild'));
        $attempt    = new PublishAttempt($descriptor, 'my-template');
        self::assertSame($descriptor, $attempt->descriptor);
        self::assertSame('my-template', $attempt->slug);
    }

    public function testRunCountersStartAtZero(): void
    {
        $flows = new MigrateRegisterFlowsRun();
        self::assertSame([0, 0, 0, 0], [$flows->moved, $flows->already, $flows->notFlows, $flows->failed]);

        $notification = $this->createStub(INotification::class);
        $l10n         = $this->createStub(IL10N::class);
        $prepare      = new NotificationPrepareRun($notification, $l10n, 'nl');
        self::assertSame(0, $prepare->rendered);
        self::assertSame($notification, $prepare->notification);
        self::assertSame($l10n, $prepare->l);
        self::assertSame('nl', $prepare->languageCode);

        $search = new FileReferenceSearch('openregister_table_1', 77);
        self::assertSame([], $search->columns);
        self::assertSame('openregister_table_1', $search->tableName);
        self::assertSame(77, $search->fileId);
    }

    public function testFileAndContactCarriersKeepTheirParts(): void
    {
        $folder = new FolderCreation('/Open Registers/Zaken', 'Zaak 1');
        self::assertSame(['/Open Registers/Zaken', 'Zaak 1'], [$folder->path, $folder->name]);

        $object = new ObjectEntity();
        $node   = $this->createStub(Node::class);
        $rename = new NodeRename($object, $node, 'nieuw.pdf');
        self::assertSame($object, $rename->object);
        self::assertSame($node, $rename->node);
        self::assertSame('nieuw.pdf', $rename->name);

        $entry = $this->createStub(IEntry::class);
        $run   = new ContactMenuRun($entry, new ContactMatches(new ContactDetails('jan@example.org', 'Jan Jansen'), [['uuid' => 'u-1']]));
        self::assertSame($entry, $run->entry);
        self::assertSame([['uuid' => 'u-1']], $run->matches);
        self::assertSame('jan@example.org', $run->primaryEmail);
        self::assertSame('Jan Jansen', $run->fullName);

        $at   = new DateTimeImmutable('2026-12-06T10:00:00Z');
        $hold = new HoldDecision('quiet-hours', $at);
        self::assertSame('quiet-hours', $hold->reason);
        self::assertSame($at, $hold->at);
    }

    public function testChunkRegistersEveryColumnOfItsTable(): void
    {
        $registered = (new Chunk())->getFieldTypes();
        self::assertNotEmpty(ChunkFieldTypes::types());
        foreach (ChunkFieldTypes::types() as $field => $type) {
            self::assertTrue(property_exists(Chunk::class, $field), "Chunk declares $field");
            self::assertSame($type, $registered[$field] ?? null, "Chunk::$field");
        }
    }

    public function testCrudToolSchemaOffersTheFiveActionsAndPaging(): void
    {
        self::assertSame(['list', 'get', 'create', 'update', 'delete'], CrudToolSchema::ACTION['action']['enum']);
        self::assertSame('string', CrudToolSchema::ACTION['action']['type']);
        self::assertSame(['limit', 'offset'], array_keys(CrudToolSchema::PAGING));
        self::assertSame('integer', CrudToolSchema::PAGING['limit']['type']);
        self::assertSame('integer', CrudToolSchema::PAGING['offset']['type']);
    }
}
