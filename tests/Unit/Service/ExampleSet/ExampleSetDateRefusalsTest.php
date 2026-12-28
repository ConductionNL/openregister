<?php

/**
 * The refusals for a declared example-set date, and the object read of a row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
final class ExampleSetDateRefusalsTest extends TestCase {

	/**
	 * A start date only has to be a date: blank, non-text and unparseable values are refused by name.
	 *
	 * @return void
	 */
	public function testAStartDateOnlyHasToBeADate(): void {
		$dates = new ExampleSetDateRefusals(today: null);

		$this->assertSame('', $dates->startRefusal(field: 'start', value: '2020-01-01'));
		$this->assertSame('start is not a date', $dates->startRefusal(field: 'start', value: '  '));
		$this->assertSame('start is not a date', $dates->startRefusal(field: 'start', value: 5));
		$this->assertSame('start "soon-ish" is not a date', $dates->startRefusal(field: 'start', value: 'soon-ish'));
	}//end testAStartDateOnlyHasToBeADate()

	/**
	 * An end date before the install day is refused, one on or after it is not, and with no install day nothing is.
	 *
	 * @return void
	 */
	public function testAnEndDateBeforeTheInstallDayIsRefused(): void {
		$today = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('Europe/Amsterdam'));
		$dates = new ExampleSetDateRefusals(today: $today);

		$this->assertSame('end "2026-06-14" lies before the install day', $dates->endRefusal(field: 'end', value: '2026-06-14'));
		$this->assertSame('', $dates->endRefusal(field: 'end', value: '2026-06-15'));
		$this->assertSame('', $dates->endRefusal(field: 'end', value: '2026-06-16'));
		$this->assertSame('end is not a date', $dates->endRefusal(field: 'end', value: ''));
		$this->assertSame('', (new ExampleSetDateRefusals(today: null))->endRefusal(field: 'end', value: '1999-01-01'));
	}//end testAnEndDateBeforeTheInstallDayIsRefused()

	/**
	 * A moment is compared on the install day's own calendar day, not in UTC.
	 *
	 * @return void
	 */
	public function testTheComparisonUsesTheInstallDaysZone(): void {
		$today = new DateTimeImmutable('2026-06-15 00:30:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('', (new ExampleSetDateRefusals(today: $today))->endRefusal(field: 'end', value: '2026-06-14T23:00:00+00:00'));
	}//end testTheComparisonUsesTheInstallDaysZone()

	/**
	 * A row names its object by uuid; a blank uuid and a failing read both give nothing.
	 *
	 * @return void
	 */
	public function testARowsObjectIsReadUnscopedAndFailuresGiveNothing(): void {
		$object  = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (mixed $id) use ($object): ObjectEntity {
				if ($id !== 'u-1') {
					throw new \RuntimeException('gone');
				}

				return $object;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);
		$rows = new ExampleSetRowObjects();

		$this->assertSame($object, $rows->objectOfRow(container: $container, uuid: 'u-1'));
		$this->assertNull($rows->objectOfRow(container: $container, uuid: 'u-2'));
		$this->assertNull($rows->objectOfRow(container: $container, uuid: '  '));
	}//end testARowsObjectIsReadUnscopedAndFailuresGiveNothing()
}//end class
