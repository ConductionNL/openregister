<?php

/**
 * The shared row checks of the example-set row kinds: the date refusal, the object-of-set test and the unscoped object read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowChecks;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowChecks
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Contract\ObjectFindOptions
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 */
class ExampleSetRowChecksTest extends TestCase {
	/**
	 * A container that hands out the given object layer.
	 *
	 * @param ObjectOperationsInterface $layer The object layer.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(ObjectOperationsInterface $layer): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($layer);

		return $container;
	}//end containerWith()

	public function testAnObjectOfRowIsReadRawWithoutAuditRbacOrMultitenancy(): void {
		$object = new ObjectEntity();
		$layer  = $this->createMock(ObjectOperationsInterface::class);
		$layer->expects($this->once())->method('find')->willReturnCallback(
			function (string|int $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($object): ObjectEntity {
				$this->assertSame('uuid-1', $id);
				$this->assertFalse($options->render);
				$this->assertFalse($options->audit);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return $object;
			}
		);

		$this->assertSame($object, (new ExampleSetRowChecks())->objectOfRow(container: $this->containerWith($layer), uuid: 'uuid-1'));
	}//end testAnObjectOfRowIsReadRawWithoutAuditRbacOrMultitenancy()

	public function testABlankUuidReadsNothing(): void {
		$layer = $this->createMock(ObjectOperationsInterface::class);
		$layer->expects($this->never())->method('find');

		$this->assertNull((new ExampleSetRowChecks())->objectOfRow(container: $this->containerWith($layer), uuid: '  '));
	}//end testABlankUuidReadsNothing()

	public function testAFailedReadIsNoObject(): void {
		$layer = $this->createMock(ObjectOperationsInterface::class);
		$layer->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull((new ExampleSetRowChecks())->objectOfRow(container: $this->containerWith($layer), uuid: 'uuid-1'));
	}//end testAFailedReadIsNoObject()

	public function testAUuidOfTheSetMatchesByIdOrByUuid(): void {
		$checks  = new ExampleSetRowChecks();
		$context = ['objects' => ['a' => ['id' => 'id-a'], 'b' => ['uuid' => 'uuid-b'], 'c' => 'not a map']];

		$this->assertTrue($checks->isObjectOfSet(uuid: 'id-a', context: $context));
		$this->assertTrue($checks->isObjectOfSet(uuid: 'uuid-b', context: $context));
		$this->assertFalse($checks->isObjectOfSet(uuid: 'other', context: $context));
		$this->assertFalse($checks->isObjectOfSet(uuid: 'not a map', context: $context));
	}//end testAUuidOfTheSetMatchesByIdOrByUuid()

	public function testABlankOrNonTextUuidIsNeverOfTheSet(): void {
		$checks  = new ExampleSetRowChecks();
		$context = ['objects' => ['a' => ['id' => '']]];

		$this->assertFalse($checks->isObjectOfSet(uuid: '', context: $context));
		$this->assertFalse($checks->isObjectOfSet(uuid: 42, context: ['objects' => [['id' => 42]]]));
		$this->assertFalse($checks->isObjectOfSet(uuid: 'x', context: []));
	}//end testABlankOrNonTextUuidIsNeverOfTheSet()

	public function testABlankOrUnparseableDateIsRefused(): void {
		$checks = new ExampleSetRowChecks();

		$this->assertSame('due is not a date', $checks->dateRefusal(field: 'due', value: ' ', context: [], isEnd: false));
		$this->assertSame('due is not a date', $checks->dateRefusal(field: 'due', value: null, context: [], isEnd: false));
		$this->assertSame('due "soonish" is not a date', $checks->dateRefusal(field: 'due', value: 'soonish', context: [], isEnd: false));
	}//end testABlankOrUnparseableDateIsRefused()

	public function testAnEndBeforeTheInstallDayIsRefusedAndAStartIsNot(): void {
		$checks  = new ExampleSetRowChecks();
		$context = ['today' => new DateTimeImmutable('2026-12-27 10:00', new DateTimeZone('Europe/Amsterdam'))];

		$this->assertSame('until "2026-12-26" lies before the install day', $checks->dateRefusal(field: 'until', value: '2026-12-26', context: $context, isEnd: true));
		$this->assertSame('', $checks->dateRefusal(field: 'from', value: '2026-12-26', context: $context, isEnd: false));
		$this->assertSame('', $checks->dateRefusal(field: 'until', value: '2026-12-27', context: $context, isEnd: true));
	}//end testAnEndBeforeTheInstallDayIsRefusedAndAStartIsNot()

	public function testTheDayIsComparedInTheInstallDaysZone(): void {
		$checks  = new ExampleSetRowChecks();
		$context = ['today' => new DateTimeImmutable('2026-12-27 00:30', new DateTimeZone('Europe/Amsterdam'))];

		// 23:30 UTC on the 26th is 00:30 on the 27th in Amsterdam: the install day itself, so not before it.
		$this->assertSame('', $checks->dateRefusal(field: 'until', value: '2026-12-26T23:30:00+00:00', context: $context, isEnd: true));
	}//end testTheDayIsComparedInTheInstallDaysZone()

	public function testAnEndIsNotRefusedWithoutAnInstallDay(): void {
		$this->assertSame('', (new ExampleSetRowChecks())->dateRefusal(field: 'until', value: '2000-01-01', context: ['today' => '2026-12-27'], isEnd: true));
	}//end testAnEndIsNotRefusedWithoutAnInstallDay()
}//end class
