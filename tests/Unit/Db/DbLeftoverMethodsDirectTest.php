<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of five public lib/Db methods no test called:
 * ObjectEntity::setUrn (read back; in the object array as `urn` only while set),
 * QualityAuditMapper::remove (a delete of that audit's row),
 * RbacPermissionCheck::onObject (fluent, sets the object and its
 * authorization), RbacMatchSql::warnArrayOperand (one warning naming the
 * operator) and MagicJsonColumnNarrower::narrow (one ALTER TABLE turning each
 * column into checked MariaDB JSON text, keeping NOT NULL and the default).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicJsonColumnNarrower;
use OCA\OpenRegister\Db\MagicMapper\RbacMatchSql;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionCheck;
use OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class DbLeftoverMethodsDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    public function testSetUrnIsReadAndSerialised(): void
    {
        $object = new ObjectEntity();
        $object->setUrn('urn:nl:zaak:1');

        $this->assertSame('urn:nl:zaak:1', $object->getUrn());
        $this->assertSame('urn:nl:zaak:1', $object->getObjectArray()['urn']);

        $object->setUrn(null);
        $this->assertNull($object->getUrn());
        $this->assertArrayNotHasKey('urn', $object->getObjectArray());
    }

    public function testRemoveDeletesTheAuditRow(): void
    {
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        $audit = new QualityAudit();
        $audit->setId(14);

        $this->assertSame($audit, (new QualityAuditMapper($db))->remove($audit));
        $this->assertContains('#1 delete(openregister_quality_audits, NULL)', $this->queryLog);
        $this->assertContains('#1 param :p1 = 14, 1', $this->queryLog);
        $this->assertContains('#1 executeStatement()', $this->queryLog);
    }

    public function testOnObjectSetsDataAndAuthorization(): void
    {
        $check = new RbacPermissionCheck(new Schema(), 'read');

        $this->assertSame($check, $check->onObject(['naam' => 'x'], ['read' => ['g']]));
        $this->assertSame(['naam' => 'x'], $check->objectData);
        $this->assertSame(['read' => ['g']], $check->objectAuthorization);

        $check->onObject(null, null);
        $this->assertNull($check->objectData);
        $this->assertNull($check->objectAuthorization);
    }

    public function testWarnArrayOperandNamesTheOperator(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('Array operand'),
            $this->callback(static fn (array $context): bool => $context['operator'] === '$gt')
        );
        $sql = new RbacMatchSql(
            $this->createStub(ConditionMatcher::class),
            new RbacSqlDialect($this->createStub(ContainerInterface::class), $logger)
        );

        $sql->warnArrayOperand('$gt');
    }

    public function testNarrowAltersEveryColumnInOneStatement(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('executeStatement')->with(
            'ALTER TABLE `oc_openregister_table_1_2` '
            . 'MODIFY `_files` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT \'[]\' CHECK (json_valid(`_files`)), '
            . 'MODIFY `_geo` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin CHECK (json_valid(`_geo`))'
        );

        (new MagicJsonColumnNarrower($db, $this->createStub(IConfig::class)))->narrow(
            'oc_openregister_table_1_2',
            [
                ['name' => '_files', 'nullable' => false, 'default' => "'[]'"],
                ['name' => '_geo', 'nullable' => true, 'default' => null],
            ]
        );
    }
}
