<?php

/**
 * ExampleSetRowObject looks up an example-set row's object without access checks.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-a-history-by-named-people
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Contract\ObjectFindOptions as BaseFindOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The lookup asks the object layer unscoped, and answers null for a blank uuid or a failed lookup.
 */
#[CoversClass(ExampleSetRowObject::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(BaseFindOptions::class)]
final class ExampleSetRowObjectTest extends TestCase
{
    /**
     * A container that hands out the given object layer.
     *
     * @param ObjectOperationsInterface $objects The object layer.
     *
     * @return ContainerInterface
     */
    private function container(ObjectOperationsInterface $objects): ContainerInterface
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

        return $container;
    }//end container()

    /**
     * A found object is returned, looked up without rendering, audit, RBAC or multitenancy.
     *
     * @return void
     */
    public function testTheObjectIsFoundUnscoped(): void
    {
        $object  = new ObjectEntity();
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->once())
            ->method('find')
            ->willReturnCallback(
                function (int|string $id, ?BaseFindOptions $options, bool $_rbac, bool $_multitenancy) use ($object): ObjectEntity {
                    $this->assertSame('row-uuid', $id);
                    $this->assertInstanceOf(ObjectFindOptions::class, $options);
                    $this->assertFalse($options->render);
                    $this->assertFalse($options->audit);
                    $this->assertFalse($_rbac);
                    $this->assertFalse($_multitenancy);

                    return $object;
                }
            );

        $this->assertSame($object, (new ExampleSetRowObject())->of(container: $this->container(objects: $objects), uuid: 'row-uuid'));
    }//end testTheObjectIsFoundUnscoped()

    /**
     * A blank uuid is no object, and the object layer is not asked.
     *
     * @return void
     */
    public function testABlankUuidIsNoObject(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->never())->method('find');

        $finder = new ExampleSetRowObject();
        $this->assertNull($finder->of(container: $this->container(objects: $objects), uuid: ''));
        $this->assertNull($finder->of(container: $this->container(objects: $objects), uuid: "  \t"));
    }//end testABlankUuidIsNoObject()

    /**
     * A lookup that throws is no object.
     *
     * @return void
     */
    public function testAFailedLookupIsNoObject(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('find')->willThrowException(new RuntimeException('not found'));

        $this->assertNull((new ExampleSetRowObject())->of(container: $this->container(objects: $objects), uuid: 'gone'));
    }//end testAFailedLookupIsNoObject()

    /**
     * A lookup that finds nothing is no object.
     *
     * @return void
     */
    public function testALookupThatFindsNothingIsNoObject(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('find')->willReturn(null);

        $this->assertNull((new ExampleSetRowObject())->of(container: $this->container(objects: $objects), uuid: 'absent'));
    }//end testALookupThatFindsNothingIsNoObject()
}//end class
