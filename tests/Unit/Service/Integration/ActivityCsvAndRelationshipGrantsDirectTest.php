<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * ActivityFeedReader::csv (named after the object, only row arrays
 * exported, an unknown object answers null) and
 * PartyRelationshipGrantResolver::grantsFor and ::declaresAny (no caller,
 * a refused verb or no declaring schema grants nothing, declarations read
 * once; an unreadable declaration grants nothing).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\Integration\ActivityFeedCriteria;
use OCA\OpenRegister\Service\Integration\ActivityFeedExport;
use OCA\OpenRegister\Service\Integration\ActivityFeedObject;
use OCA\OpenRegister\Service\Integration\ActivityFeedReader;
use OCA\OpenRegister\Service\Integration\ActivityFeedService;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipSources;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;

class ActivityCsvAndRelationshipGrantsDirectTest extends TestCase
{
    private function reader(?ObjectEntity $object, ActivityFeedExport $export): ActivityFeedReader
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->once())->method('setObject')->with('obj-1');
        if ($object === null) {
            $objects->method('getObject')->willThrowException(new DoesNotExistException('gone'));
        } else {
            $objects->method('getObject')->willReturn($object);
        }

        return new ActivityFeedReader(
            $this->createMock(ActivityFeedService::class),
            $export,
            (new ReflectionClass(ActivityFeedCriteria::class))->newInstanceWithoutConstructor(),
            $objects,
            $this->createMock(ObjectTimelineInterface::class)
        );
    }

    public function testCsvIsNamedAfterTheObjectAndExportsOnlyRows(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('obj-1');
        $export = $this->createMock(ActivityFeedExport::class);
        $export->expects($this->once())->method('toCsv')->with([['type' => 'note'], ['type' => 'mail']])->willReturn("type\nnote\nmail\n");

        $csv = $this->reader($object, $export)->csv(
            new ActivityFeedObject('3', '7', 'obj-1'),
            ['a' => ['type' => 'note'], 'b' => 'kapot', 'c' => ['type' => 'mail']]
        );

        $this->assertSame(['name' => 'activity-obj-1.csv', 'csv' => "type\nnote\nmail\n"], $csv);
    }

    public function testCsvOfAnUnknownObjectIsNull(): void
    {
        $export = $this->createMock(ActivityFeedExport::class);
        $export->expects($this->never())->method('toCsv');

        $this->assertNull($this->reader(null, $export)->csv(new ActivityFeedObject('3', '7', 'obj-1'), [['type' => 'note']]));
    }

    private function resolver(SchemaMapperInterface $schemas): PartyRelationshipGrantResolver
    {
        return new PartyRelationshipGrantResolver(
            new PartyRelationshipSources(
                $schemas,
                $this->createMock(PartyRelationshipRecordsInterface::class),
                $this->createMock(PartyRoleSlotResolver::class)
            ),
            $this->createMock(ITimeFactory::class),
            new NullLogger()
        );
    }

    public function testNoDeclarationGrantsNothingAndIsReadOnce(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects($this->once())->method('findAllWithConfigurationKey')->willReturn([]);
        $resolver = $this->resolver($schemas);
        $object   = new ObjectEntity();
        $object->setUuid('obj-1');

        $this->assertSame([], $resolver->grantsFor('anna', $object, ['read', 'update', 'manage']));
        $this->assertSame([], $resolver->grantsFor(null, $object, ['read']));
        $this->assertFalse($resolver->declaresAny());
    }

    public function testARefusedVerbOrAnonymousCallerNeverReadsDeclarations(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects($this->never())->method('findAllWithConfigurationKey');
        $resolver = $this->resolver($schemas);
        $object   = new ObjectEntity();
        $object->setUuid('obj-1');

        $this->assertSame([], $resolver->grantsFor('anna', $object, ['manage']));
        $this->assertSame([], $resolver->grantsFor('', $object, ['read']));
        $this->assertSame([], $resolver->grantsFor('anna', new ObjectEntity(), ['read']));
    }

    public function testUnreadableDeclarationsGrantNothing(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('findAllWithConfigurationKey')->willThrowException(new RuntimeException('db down'));
        $resolver = $this->resolver($schemas);
        $object   = new ObjectEntity();
        $object->setUuid('obj-1');

        $this->assertFalse($resolver->declaresAny());
        $this->assertSame([], $resolver->grantsFor('anna', $object, ['read']));
    }
}
