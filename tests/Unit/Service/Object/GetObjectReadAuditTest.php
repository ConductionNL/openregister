<?php

/**
 * Unit tests for GetObjectReadAudit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use JsonSerializable;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Object\GetObjectReadAudit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * GetObjectReadAudit decides whether a read is audited, registers it, and lists an object's trail.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(GetObjectReadAudit::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
final class GetObjectReadAuditTest extends TestCase
{

    /**
     * The audit trail mapper double.
     *
     * @var AuditTrailMapperInterface&MockObject
     */
    private AuditTrailMapperInterface&MockObject $trail;

    /**
     * The read history double.
     *
     * @var ReadHistoryInterface&MockObject
     */
    private ReadHistoryInterface&MockObject $history;

    /**
     * The audit under test.
     *
     * @var GetObjectReadAudit
     */
    private GetObjectReadAudit $audit;

    /**
     * Set up the doubles and the audit.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->trail   = $this->createMock(AuditTrailMapperInterface::class);
        $this->history = $this->createMock(ReadHistoryInterface::class);
        $this->audit   = new GetObjectReadAudit(auditTrailMapper: $this->trail, readHistory: $this->history);
    }//end setUp()

    /**
     * A schema with the given configuration.
     *
     * @param array|null $configuration The configuration.
     *
     * @return Schema
     */
    private static function schema(?array $configuration): Schema
    {
        $schema = new Schema();
        $schema->setConfiguration($configuration);

        return $schema;
    }//end schema()

    /**
     * Reads are audited unless the schema sets the annotation to exactly false.
     *
     * @return void
     */
    public function testReadsAreAuditedUnlessTheSchemaOptsOut(): void
    {
        $this->assertTrue($this->audit->auditsReads(schema: null));
        $this->assertTrue($this->audit->auditsReads(schema: self::schema(configuration: null)));
        $this->assertTrue($this->audit->auditsReads(schema: self::schema(configuration: ['other' => false])));
        $this->assertTrue($this->audit->auditsReads(schema: self::schema(configuration: [Schema::AUDIT_READS_ANNOTATION => true])));
        $this->assertTrue($this->audit->auditsReads(schema: self::schema(configuration: [Schema::AUDIT_READS_ANNOTATION => 'false'])));
        $this->assertFalse($this->audit->auditsReads(schema: self::schema(configuration: [Schema::AUDIT_READS_ANNOTATION => false])));
    }//end testReadsAreAuditedUnlessTheSchemaOptsOut()

    /**
     * An audited read is registered and its log entry set as the object's last log.
     *
     * @return void
     */
    public function testAnAuditedReadSetsTheLastLog(): void
    {
        $object = new ObjectEntity();
        $log    = new class implements JsonSerializable {

            /**
             * The serialised entry.
             *
             * @return array
             */
            public function jsonSerialize(): array
            {
                return ['action' => 'read', 'id' => 7];
            }//end jsonSerialize()
        };
        $this->history->expects($this->once())->method('registerAuditRead')->with($object)->willReturn($log);

        $this->assertSame($object, $this->audit->withReadRegistered(object: $object, audit: true));
        $this->assertSame(['action' => 'read', 'id' => 7], $object->getLastLog());
    }//end testAnAuditedReadSetsTheLastLog()

    /**
     * A read registered without a log entry leaves the last log as it was.
     *
     * @return void
     */
    public function testARegisteredReadWithoutAnEntryLeavesTheLastLog(): void
    {
        $object = new ObjectEntity();
        $this->history->expects($this->once())->method('registerAuditRead')->willReturn(null);

        $this->audit->withReadRegistered(object: $object, audit: true);

        $this->assertNull($object->getLastLog());
    }//end testARegisteredReadWithoutAnEntryLeavesTheLastLog()

    /**
     * An unaudited read is not registered.
     *
     * @return void
     */
    public function testAnUnauditedReadIsNotRegistered(): void
    {
        $object = new ObjectEntity();
        $this->history->expects($this->never())->method('registerAuditRead');

        $this->assertSame($object, $this->audit->withReadRegistered(object: $object, audit: false));
        $this->assertNull($object->getLastLog());
    }//end testAnUnauditedReadIsNotRegistered()

    /**
     * The trail is read by the object's uuid only, unbounded and newest first; other filters pass through.
     *
     * @return void
     */
    public function testFindLogsReadsTheTrailByUuid(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('uuid-1');
        $rows = [['id' => 1]];
        $this->trail->expects($this->once())
            ->method('findTrail')
            ->with(
                $this->callback(
                    static fn (ListQuery $query): bool => $query->filters === ['action' => 'update', 'object_uuid' => 'uuid-1']
                        && $query->sort === ['created' => 'DESC']
                        && $query->isUnbounded() === true
                )
            )
            ->willReturn($rows);

        $logs = $this->audit->findLogs(
            object: $object,
            filters: ['object' => 5, 'register' => 2, 'schema' => 3, 'action' => 'update', 'object_uuid' => 'other']
        );

        $this->assertSame($rows, $logs);
    }//end testFindLogsReadsTheTrailByUuid()

    /**
     * No filters at all still reads the object's trail.
     *
     * @return void
     */
    public function testFindLogsWithoutFilters(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('uuid-2');
        $this->trail->expects($this->once())
            ->method('findTrail')
            ->with($this->callback(static fn (ListQuery $query): bool => $query->filters === ['object_uuid' => 'uuid-2']))
            ->willReturn([]);

        $this->assertSame([], $this->audit->findLogs(object: $object, filters: null));
    }//end testFindLogsWithoutFilters()
}//end class
