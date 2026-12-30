<?php

/**
 * OpenRegister - the save handler reads the row its caller already found.
 *
 * ObjectService finds the stored row once to judge an update and hands it to
 * SaveObject. The handler reuses a copy of that row when it is the live row of
 * the save's uuid in the save's register and schema, and finds the row itself
 * otherwise (openregister#21028).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec exclude Performance only: openregister#21028, no behaviour change.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The stored row a save call carries replaces the handler's own lookup only when it is the same row.
 */
class SaveObjectKnownStoredRowTest extends TestCase
{
    private const UUID = '5b0c4b9e-6d0e-4f43-9a51-6a0f3c2d1e11';

    /**
     * The handler under test, built without its constructor, with a mapper that counts finds.
     *
     * @var SaveObject
     */
    private SaveObject $handler;

    /**
     * How many times the handler asked the mapper for the row.
     *
     * @var int
     */
    private int $finds = 0;

    /**
     * The row the mapper returns.
     *
     * @var ObjectEntity
     */
    private ObjectEntity $mapperRow;

    /**
     * Build the handler with a counting mapper.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mapperRow = $this->row(uuid: self::UUID, register: '3', schema: '7');
        $mapper          = $this->createMock(originalClassName: MagicMapperInterface::class);
        $mapper->method('find')->willReturnCallback(function () {
            $this->finds++;
            return $this->mapperRow;
        });

        $this->handler = (new \ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
        (function (MagicMapperInterface $mapper): void {
            $this->objectEntityMapper = $mapper;
        })->call($this->handler, $mapper);
    }//end setUp()

    /**
     * The caller's row is reused, as a copy, and the mapper is not asked.
     *
     * @return void
     */
    public function testTheCallersRowIsReusedAsACopy(): void
    {
        $known = $this->row(uuid: self::UUID, register: '3', schema: '7');
        $found = $this->findStored(call: $this->call(stored: $known));

        $this->assertSame(expected: 0, actual: $this->finds);
        $this->assertNotSame(expected: $known, actual: $found);
        $this->assertSame(expected: $known->getObject(), actual: $found->getObject());

        $before = $known->getObject();
        $found->setObject(['title' => 'changed']);
        $this->assertSame(expected: $before, actual: $known->getObject());
        $this->assertSame(expected: 'stored', actual: $known->getObject()['title']);
    }//end testTheCallersRowIsReusedAsACopy()

    /**
     * The uuid matches case-insensitively, as the handler's own check does.
     *
     * @return void
     */
    public function testTheUuidMatchesWithoutCase(): void
    {
        $known = $this->row(uuid: strtoupper(self::UUID), register: '3', schema: '7');
        $this->findStored(call: $this->call(stored: $known));

        $this->assertSame(expected: 0, actual: $this->finds);
    }//end testTheUuidMatchesWithoutCase()

    /**
     * Without a row from the caller the handler finds it.
     *
     * @return void
     */
    public function testWithoutACallerRowTheHandlerFindsIt(): void
    {
        $found = $this->findStored(call: $this->call(stored: null));

        $this->assertSame(expected: 1, actual: $this->finds);
        $this->assertSame(expected: $this->mapperRow, actual: $found);
    }//end testWithoutACallerRowTheHandlerFindsIt()

    /**
     * A row of another uuid, register or schema, or a deleted row, is not reused.
     *
     * @return void
     */
    public function testAnotherRowIsNotReused(): void
    {
        $deleted = $this->row(uuid: self::UUID, register: '3', schema: '7');
        $deleted->setDeleted(['deleted' => '2026-12-28T10:00:00+00:00']);

        $others = [
            'another uuid'     => $this->row(uuid: 'a1a1a1a1-0000-4000-8000-000000000000', register: '3', schema: '7'),
            'another register' => $this->row(uuid: self::UUID, register: '4', schema: '7'),
            'another schema'   => $this->row(uuid: self::UUID, register: '3', schema: '8'),
            'a deleted row'    => $deleted,
        ];

        foreach ($others as $what => $other) {
            $this->finds = 0;
            $found       = $this->findStored(call: $this->call(stored: $other));

            $this->assertSame(expected: 1, actual: $this->finds, message: $what.' is found again');
            $this->assertSame(expected: $this->mapperRow, actual: $found, message: $what.' is not used');
        }
    }//end testAnotherRowIsNotReused()

    /**
     * A miss is remembered on the call, so a second lookup in the same save asks the mapper nothing.
     *
     * @return void
     */
    public function testAMissIsLookedUpOnce(): void
    {
        $mapper = $this->createMock(originalClassName: MagicMapperInterface::class);
        $mapper->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('missing'));
        $this->handler = (new \ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
        (function (MagicMapperInterface $mapper): void {
            $this->objectEntityMapper = $mapper;
        })->call($this->handler, $mapper);

        $call = $this->call(stored: null);
        foreach ([1, 2] as $attempt) {
            try {
                $this->findStored(call: $call);
                $this->fail(message: 'Attempt '.$attempt.' finds no object.');
            } catch (DoesNotExistException $miss) {
                $this->assertSame(expected: 'missing', actual: $miss->getMessage());
            }
        }
    }//end testAMissIsLookedUpOnce()

    /**
     * The guards carry the caller's row to the call; a plain write carries none.
     *
     * @return void
     */
    public function testTheGuardsCarryTheRow(): void
    {
        $known = $this->row(uuid: self::UUID, register: '3', schema: '7');

        $this->assertSame(expected: $known, actual: (new ObjectSaveGuards(stored: $known))->stored);
        $this->assertNull(actual: (new ObjectSaveGuards())->stored);
    }//end testTheGuardsCarryTheRow()

    /**
     * Run the handler's private lookup.
     *
     * @param ObjectSaveCall $call The save call.
     *
     * @return ObjectEntity The row the handler would update.
     */
    private function findStored(ObjectSaveCall $call): ObjectEntity
    {
        $method = new \ReflectionMethod(SaveObject::class, 'findStoredObject');

        return $method->invoke($this->handler, $call);
    }//end findStored()

    /**
     * A save call for UUID in register 3 and schema 7.
     *
     * @param ObjectEntity|null $stored The caller's row.
     *
     * @return ObjectSaveCall The call.
     */
    private function call(?ObjectEntity $stored): ObjectSaveCall
    {
        $register = new Register();
        $register->setId(3);
        $schema = new Schema();
        $schema->setId(7);

        $call           = new ObjectSaveCall();
        $call->uuid     = self::UUID;
        $call->register = $register;
        $call->schema   = $schema;
        $call->stored   = $stored;

        return $call;
    }//end call()

    /**
     * A stored row.
     *
     * @param string $uuid     The uuid.
     * @param string $register The register id.
     * @param string $schema   The schema id.
     *
     * @return ObjectEntity The row.
     */
    private function row(string $uuid, string $register, string $schema): ObjectEntity
    {
        $row = new ObjectEntity();
        $row->setUuid($uuid);
        $row->setRegister($register);
        $row->setSchema($schema);
        $row->setObject(['title' => 'stored']);

        return $row;
    }//end row()
}//end class
