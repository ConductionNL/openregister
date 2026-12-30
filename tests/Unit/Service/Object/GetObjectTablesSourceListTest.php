<?php

/**
 * A schema bound to a Tables table lists its live rows and leaves the magic table alone.
 *
 * GetObject::findAll() is the service behind `GET /api/objects/{register}/{schema}`.
 * These tests run it with the real Tables provider, mocked only at the
 * TablesTableReader boundary (the Tables app is not installed under CI), and
 * a MagicMapper that fails the test on any call.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\GetObjectReadAudit;
use OCA\OpenRegister\Service\Object\GetObjectSources;
use OCA\OpenRegister\Service\Object\ObjectListRequest;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\ObjectSource\TablesColumnMapper;
use OCA\OpenRegister\Service\ObjectSource\TablesObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\TablesProviderParts;
use OCA\OpenRegister\Service\ObjectSource\TablesReadScope;
use OCA\OpenRegister\Service\ObjectSource\TablesSchemaSyncService;
use OCA\OpenRegister\Service\ObjectSource\TablesTableReader;
use OCA\OpenRegister\Service\ObjectSource\TablesUuidDeriver;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Scenario "Bound schema returns live rows" of the tables-virtual-register spec.
 */
class GetObjectTablesSourceListTest extends TestCase
{

    /**
     * The Tables boundary: the only mocked part of the provider.
     *
     * @var TablesTableReader&MockObject
     */
    private $reader;

    /**
     * The magic table: any call on it fails the test.
     *
     * @var MagicMapper&MockObject
     */
    private $magic;

    /**
     * Build the reader and a magic mapper that must stay untouched.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->reader = $this->createMock(TablesTableReader::class);
        $this->reader->method('isAvailable')->willReturn(true);
        $this->reader->method('listColumns')->willReturn(
            [
                ['id' => 1, 'title' => 'Name', 'technicalName' => 'name', 'type' => 'text'],
                ['id' => 2, 'title' => 'Seats', 'technicalName' => 'seats', 'type' => 'number'],
            ]
        );

        $this->magic = $this->createMock(MagicMapper::class);
        $this->magic->expects($this->never())->method($this->anything());
    }//end setUp()

    /**
     * GetObject with the real Tables provider registered as `tables`, read by alice.
     *
     * @return GetObject
     */
    private function getObject(): GetObject
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $userSession = $this->createMock(IUserSession::class);
        $userSession->method('getUser')->willReturn($user);

        $deriver  = new TablesUuidDeriver();
        $provider = new TablesObjectSourceProvider(
            parts: new TablesProviderParts(
                reader: $this->reader,
                columnMapper: new TablesColumnMapper($deriver, new NullLogger()),
                uuidDeriver: $deriver,
                syncService: $this->createMock(TablesSchemaSyncService::class)
            ),
            session: new LinkSessionRuntime(userSession: $userSession, logger: new NullLogger())
        );

        $registry = $this->createMock(ObjectSourceRegistry::class);
        $registry->method('get')->willReturnCallback(
            static fn (string $name): ?object => ($name === 'tables' ? $provider : null)
        );

        return new GetObject(
            objectMapper: $this->magic,
            audit: new GetObjectReadAudit(
                auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
                readHistory: $this->createMock(ReadHistoryInterface::class)
            ),
            sources: new GetObjectSources(objectSourceRegistry: $registry, logger: new NullLogger())
        );
    }//end getObject()

    /**
     * The list request of `GET /api/objects/{register}/{schema}` for a schema bound to table 5.
     *
     * @return ObjectListRequest
     */
    private static function request(): ObjectListRequest
    {
        $register = new Register();
        $register->setId(30);
        $schema = new Schema();
        $schema->setId(300);
        $schema->setSlug('venue');
        $schema->setConfiguration(
            ['x-openregister-object-source' => ['provider' => 'tables', 'config' => ['tableId' => 5]]]
        );

        return new ObjectListRequest(
            query: new ListQuery(limit: 10, offset: 0),
            scope: new ReadScope(register: $register, schema: $schema),
            selection: new ObjectSelection()
        );
    }//end request()

    /**
     * Each row of the bound table comes back as an object whose properties are its cells, by column.
     *
     * @return void
     */
    public function testEveryRowIsAVirtualObjectWithItsCellsByColumn(): void
    {
        $this->reader->expects($this->once())
            ->method('findRows')
            ->with((new TablesReadScope(5, 'alice'))->withPage(limit: 10, offset: 0))
            ->willReturn(
                [
                    ['id' => 41, 'cells' => [['columnId' => 1, 'value' => 'Paradiso'], ['columnId' => 2, 'value' => 1500]]],
                    ['id' => 42, 'cells' => [['columnId' => 1, 'value' => 'Melkweg'], ['columnId' => 2, 'value' => 700]]],
                ]
            );

        $objects = array_values($this->getObject()->findAll(request: self::request()));

        $this->assertCount(2, $objects);
        $deriver = new TablesUuidDeriver();
        $this->assertSame('Paradiso', $objects[0]->getObject()['name']);
        $this->assertEquals(1500, $objects[0]->getObject()['seats']);
        $this->assertSame($deriver->deriveObjectUuid(tableId: 5, rowId: 41), $objects[0]->getUuid());
        $this->assertSame('Melkweg', $objects[1]->getObject()['name']);
        $this->assertEquals(700, $objects[1]->getObject()['seats']);
        $this->assertSame($deriver->deriveObjectUuid(tableId: 5, rowId: 42), $objects[1]->getUuid());
    }//end testEveryRowIsAVirtualObjectWithItsCellsByColumn()

    /**
     * An empty table lists nothing, and still reads nothing from or writes nothing to the magic table.
     *
     * @return void
     */
    public function testAnEmptyTableListsNothingAndLeavesTheMagicTableAlone(): void
    {
        $this->reader->expects($this->once())->method('findRows')->willReturn([]);

        $this->assertSame([], $this->getObject()->findAll(request: self::request()));
    }//end testAnEmptyTableListsNothingAndLeavesTheMagicTableAlone()
}//end class
