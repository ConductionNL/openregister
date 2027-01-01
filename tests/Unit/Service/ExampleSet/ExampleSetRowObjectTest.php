<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ExampleSetRowObject: an example-set row's object is found by its uuid
 * without access or tenant scoping, unrendered and unaudited; a blank uuid or
 * a failing lookup yields no object.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ExampleSetRowObjectTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private ContainerInterface&MockObject $container;

	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->with(ObjectOperationsInterface::class)->willReturn($this->objects);
	}

	public function testTheObjectIsFoundUnscopedUnrenderedAndUnaudited(): void {
		$object = new ObjectEntity();
		$this->objects->expects($this->once())
			->method('find')
			->with(
				$this->identicalTo('5f0c2f6e-0000-4000-8000-000000000001'),
				$this->callback(static fn (ObjectFindOptions $options): bool => $options->render === false && $options->audit === false),
				$this->identicalTo(false),
				$this->identicalTo(false)
			)
			->willReturn($object);

		$this->assertSame($object, (new ExampleSetRowObject())->of($this->container, '5f0c2f6e-0000-4000-8000-000000000001'));
	}

	public function testABlankUuidYieldsNoObjectWithoutALookup(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertNull((new ExampleSetRowObject())->of($this->container, '   '));
	}

	public function testAFailingLookupYieldsNoObject(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull((new ExampleSetRowObject())->of($this->container, 'missing'));
	}
}
