<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of LogService::logsOf and ::countOf, which no test called by
 * name (the string wrappers getLogs/count are tested): the object is found in
 * the route's register and schema, its uuid is added to the caller's filters,
 * the page defaults to 20 from 0 newest first, and the count reads the trail
 * unbounded.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\LogService;
use PHPUnit\Framework\TestCase;

class LogServiceObjectRefTest extends TestCase
{
    /**
     * The trail queries the service sent.
     *
     * @var ListQuery[]
     */
    private array $queries = [];

    private function service(): LogService
    {
        $register = new Register();
        $register->setId(1);
        $schema = new Schema();
        $schema->setId(2);
        $object = new ObjectEntity();
        $object->setUuid('o-42');

        $registers = $this->createStub(RegisterMapper::class);
        $registers->method('find')->willReturn($register);
        $schemas = $this->createStub(SchemaMapper::class);
        $schemas->method('find')->willReturn($schema);
        $objects = $this->createStub(MagicMapper::class);
        $objects->method('findInRegisterSchemaTable')->willReturn($object);
        $trail = $this->createStub(AuditTrailMapper::class);
        $trail->method('findTrail')->willReturnCallback(
            function (ListQuery $query): array {
                $this->queries[] = $query;
                return ['a', 'b', 'c'];
            }
        );

        return new LogService(
            $trail,
            new SchemaCatalog($registers, $schemas, $objects),
            new \OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker(schemaMapper: $schemas, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)),
            new \OCA\OpenRegister\Service\LogExportFormatter()
        );
    }

    public function testLogsOfAddsTheObjectUuidAndDefaultsThePage(): void
    {
        $logs = $this->service()->logsOf(new ObjectRef(1, 2, '42'), ['filters' => ['action' => 'update']]);

        $this->assertSame(['a', 'b', 'c'], $logs);
        $query = $this->queries[0];
        $this->assertSame(['action' => 'update', 'object_uuid' => 'o-42'], $query->filters);
        $this->assertSame(20, $query->limit);
        $this->assertSame(0, $query->offset);
        $this->assertSame(['created' => 'DESC'], $query->sort);
    }

    public function testCountOfReadsUnbounded(): void
    {
        $this->assertSame(3, $this->service()->countOf(new ObjectRef(1, 2, '42'), ['search' => 'besluit']));

        $query = $this->queries[0];
        $this->assertSame(ListQuery::UNBOUNDED, $query->limit);
        $this->assertSame(['object_uuid' => 'o-42'], $query->filters);
        $this->assertSame('besluit', $query->search);
    }
}
