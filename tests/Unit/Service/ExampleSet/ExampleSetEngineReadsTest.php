<?php

/**
 * ExampleSetEngineReads hands the example-set engine a row's object and a date refusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusal;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDate;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineReads;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Both reads answer what the helper they hand over to answers.
 */
#[CoversClass(ExampleSetEngineReads::class)]
#[UsesClass(ExampleSetRowObject::class)]
#[UsesClass(ExampleSetDateRefusal::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDate::class)]
final class ExampleSetEngineReadsTest extends TestCase
{
    /**
     * The object read returns the object the object layer finds.
     *
     * @return void
     */
    public function testTheObjectReadReturnsTheFoundObject(): void
    {
        $object  = new ObjectEntity();
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->once())->method('find')->willReturn($object);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn($objects);

        $this->assertSame($object, (new ExampleSetEngineReads())->object(container: $container, uuid: 'row-uuid'));
    }//end testTheObjectReadReturnsTheFoundObject()

    /**
     * The object read of a blank uuid is null.
     *
     * @return void
     */
    public function testTheObjectReadOfABlankUuidIsNull(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->never())->method('find');
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn($objects);

        $this->assertNull((new ExampleSetEngineReads())->object(container: $container, uuid: ' '));
    }//end testTheObjectReadOfABlankUuidIsNull()

    /**
     * The date refusal names a value that is no date or lies before the install day, and is empty otherwise.
     *
     * @return void
     */
    public function testTheDateRefusalIsTheRefusersAnswer(): void
    {
        $reads = new ExampleSetEngineReads();
        $today = new DateTimeImmutable('2026-12-29');

        $this->assertSame('dueDate "soon" is not a date', $reads->dateRefusal(field: 'dueDate', date: new ExampleSetDate(value: 'soon', notBefore: $today)));
        $this->assertSame(
            'dueDate "2026-12-01" lies before the install day',
            $reads->dateRefusal(field: 'dueDate', date: new ExampleSetDate(value: '2026-12-01', notBefore: $today))
        );
        $this->assertSame('', $reads->dateRefusal(field: 'dueDate', date: new ExampleSetDate(value: '2027-01-15', notBefore: $today)));
    }//end testTheDateRefusalIsTheRefusersAnswer()
}//end class
