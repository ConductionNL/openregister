<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for two repair helpers no test named. VirtualRegisterSeed
 * finds the register by slug without RBAC or tenancy and creates it from
 * the definition only when that fails, attaches a schema once, and writes
 * the register back only when something was attached. MagicTableSweepRun
 * skips the pass (null) when the tables cannot be listed and reports what
 * it checked, changed and could not change in one line.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Repair\MagicTableSweepRun;
use OCA\OpenRegister\Repair\VirtualRegisterSeed;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RepairRunCarriersTest extends TestCase
{
    private function catalog(RegisterMapperInterface $registers): SchemaCatalogInterface
    {
        $catalog = $this->createStub(SchemaCatalogInterface::class);
        $catalog->method('registers')->willReturn($registers);
        return $catalog;
    }

    private function register(array $schemas): Register
    {
        $register = new Register();
        $register->setSchemas($schemas);
        return $register;
    }

    private function schema(int $id): Schema
    {
        $schema = new Schema();
        $schema->setId($id);
        return $schema;
    }

    public function testSeedFindsTheRegisterBySlugWithoutRbacOrTenancy(): void
    {
        $existing  = $this->register([1]);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects(self::once())->method('find')->with('directory', false, false)->willReturn($existing);
        $registers->expects(self::never())->method('createFromArray');

        $seed = new VirtualRegisterSeed($this->catalog($registers), ['slug' => 'directory']);
        self::assertSame($existing, $seed->register);
    }

    public function testSeedCreatesTheRegisterFromTheDefinitionWhenNotFound(): void
    {
        $created   = $this->register([]);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->method('find')->willThrowException(new DoesNotExistException('none'));
        $registers->expects(self::once())->method('createFromArray')
            ->with(['slug' => 'directory', 'title' => 'Directory'])->willReturn($created);

        $seed = new VirtualRegisterSeed($this->catalog($registers), ['slug' => 'directory', 'title' => 'Directory']);
        self::assertSame($created, $seed->register);
    }

    public function testSeedWritesBackOnlyNewSchemasOnce(): void
    {
        $register  = $this->register([1, 2]);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects(self::once())->method('update')->with($register)->willReturn($register);

        $registers->method('find')->willReturn($register);
        $seed = new VirtualRegisterSeed($this->catalog($registers), ['slug' => 'directory']);
        $seed->attach($this->schema(2));
        $seed->attach($this->schema(3));
        $seed->attach($this->schema(3));
        $seed->save($this->catalog($registers));

        self::assertSame([1, 2, 3], $register->getSchemas());
    }

    public function testSeedWithNothingNewWritesNothing(): void
    {
        $register  = $this->register([1, 2]);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects(self::never())->method('update');

        $registers->method('find')->willReturn($register);
        $seed = new VirtualRegisterSeed($this->catalog($registers), ['slug' => 'directory']);
        $seed->attach($this->schema(1));
        $seed->save($this->catalog($registers));

        self::assertSame([1, 2], $register->getSchemas());
    }

    public function testSweepListsTablesAndReportsTheCounts(): void
    {
        $output = $this->createMock(IOutput::class);
        $output->expects(self::once())->method('info')
            ->with('Checked 2 object table(s) for state columns: 1 added, 1 could not be.');
        $mapper = $this->createStub(ObjectTablesInterface::class);
        $mapper->method('listMagicTableNames')->willReturn(['t_1', 't_2']);

        $sweep = new MagicTableSweepRun('AddObjectStateColumns', $output);
        self::assertSame([0, 0], [$sweep->changed, $sweep->failed]);
        self::assertSame(['t_1', 't_2'], $sweep->listTables($mapper, $this->createStub(LoggerInterface::class)));
        $sweep->changed++;
        $sweep->failed++;
        $sweep->report('state columns', 'added');
    }

    public function testSweepSkipsWhenTheTablesCannotBeListed(): void
    {
        /** @var IOutput&MockObject $output */
        $output = $this->createMock(IOutput::class);
        $output->expects(self::once())->method('info')
            ->with('Checked 0 object table(s) for widths: 0 widened, 0 could not be.');
        $mapper = $this->createStub(ObjectTablesInterface::class);
        $mapper->method('listMagicTableNames')->willThrowException(new RuntimeException('no db'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')
            ->with('[WidenMagicNumberColumns] Could not list magic tables, skipping: no db');

        $sweep = new MagicTableSweepRun('WidenMagicNumberColumns', $output);
        self::assertNull($sweep->listTables($mapper, $logger));
        $sweep->report('widths', 'widened');
    }
}
