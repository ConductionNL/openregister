<?php

/**
 * Tests for ObjectEventFilterRun
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\ObjectEventFilterRun;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * The register and schema an object event targets, and the run's defaults.
 */
class ObjectEventFilterRunTest extends TestCase
{


    /**
     * An object with the given register and schema.
     *
     * @param string|null $register The register id.
     * @param string|null $schema   The schema id.
     *
     * @return ObjectEntity The object.
     */
    private static function object(?string $register, ?string $schema): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setRegister($register);
        $object->setSchema($schema);
        return $object;

    }//end object()


    /**
     * A created event yields the register and schema of its object, as strings.
     *
     * @return void
     */
    public function testCreatedEventGivesRegisterAndSchema(): void
    {
        $event = new ObjectCreatedEvent(self::object(register: '5', schema: '7'));

        $this->assertSame(['5', '7', true], ObjectEventFilterRun::targetOf(event: $event));

    }//end testCreatedEventGivesRegisterAndSchema()


    /**
     * An updated event yields the register and schema of the new object.
     *
     * @return void
     */
    public function testUpdatedEventReadsTheNewObject(): void
    {
        $event = new ObjectUpdatedEvent(
            self::object(register: 'reg-new', schema: 'schema-new'),
            self::object(register: 'reg-old', schema: 'schema-old')
        );

        $this->assertSame(['reg-new', 'schema-new', true], ObjectEventFilterRun::targetOf(event: $event));

    }//end testUpdatedEventReadsTheNewObject()


    /**
     * An event that only has getNewObject() is read through it.
     *
     * @return void
     */
    public function testEventWithOnlyGetNewObjectIsRead(): void
    {
        $object = self::object(register: '1', schema: '2');
        $event  = new class($object) extends Event {
            /**
             * Hold the object.
             *
             * @param ObjectEntity $object The written object.
             */
            public function __construct(private readonly ObjectEntity $object)
            {
                parent::__construct();
            }

            /**
             * The written object.
             *
             * @return ObjectEntity The object.
             */
            public function getNewObject(): ObjectEntity
            {
                return $this->object;
            }
        };

        $this->assertSame(['1', '2', true], ObjectEventFilterRun::targetOf(event: $event));

    }//end testEventWithOnlyGetNewObjectIsRead()


    /**
     * An object without a register or schema still counts as an object, with null ids.
     *
     * @return void
     */
    public function testMissingIdsStayNull(): void
    {
        $event = new ObjectCreatedEvent(self::object(register: null, schema: '9'));

        $this->assertSame([null, '9', true], ObjectEventFilterRun::targetOf(event: $event));

        $event = new ObjectCreatedEvent(self::object(register: '3', schema: null));

        $this->assertSame(['3', null, true], ObjectEventFilterRun::targetOf(event: $event));

    }//end testMissingIdsStayNull()


    /**
     * An event without an object getter is not an object event.
     *
     * @return void
     */
    public function testEventWithoutObjectIsNoTarget(): void
    {
        $this->assertSame([null, null, false], ObjectEventFilterRun::targetOf(event: new Event()));

    }//end testEventWithoutObjectIsNoTarget()


    /**
     * A getter that returns something other than an object entity is not an object event.
     *
     * @return void
     */
    public function testNonEntityObjectIsNoTarget(): void
    {
        $event = new class extends Event {
            /**
             * Not an object entity.
             *
             * @return array<string, string> A plain array.
             */
            public function getObject(): array
            {
                return ['register' => '5', 'schema' => '7'];
            }
        };

        $this->assertSame([null, null, false], ObjectEventFilterRun::targetOf(event: $event));

    }//end testNonEntityObjectIsNoTarget()


    /**
     * A fresh run has no id and is not a schema run.
     *
     * @return void
     */
    public function testAFreshRunHasNoIdAndIsNoSchemaRun(): void
    {
        $run = new ObjectEventFilterRun();

        $this->assertNull($run->id);
        $this->assertFalse($run->isSchema);

    }//end testAFreshRunHasNoIdAndIsNoSchemaRun()


}//end class
