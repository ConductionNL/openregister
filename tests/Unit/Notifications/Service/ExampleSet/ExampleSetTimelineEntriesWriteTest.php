<?php

/**
 * Characterisation test of ExampleSetTimelineEntries::write().
 *
 * Pins every field of a written entry, the reuse of an entry an earlier
 * install wrote, and the error for a missing object or a failed write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- test doubles named for what they stand in for.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class ExampleSetTimelineEntriesWriteTest extends TestCase {
	private TrustedObjectReadInterface&MockObject $parties;

	private TimelineSeedInterface&MockObject $seeds;

	private ExampleSetTimelineEntries $entries;

	protected function setUp(): void {
		parent::setUp();
		$this->parties = $this->createMock(TrustedObjectReadInterface::class);
		$this->seeds = $this->createMock(TimelineSeedInterface::class);
		$this->entries = new ExampleSetTimelineEntries(container: $this->containerOf());
	}

	private function containerOf(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => match ($id) {
			TrustedObjectReadInterface::class => $this->parties,
			TimelineSeedInterface::class => $this->seeds,
		});
		return $container;
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('7');
		$object->setSchema('9');
		return $object;
	}

	private static function row(array $extra = []): ExampleSetRow {
		return new ExampleSetRow(
			'alpha',
			'status-1',
			[...[
				'object' => 'obj-1',
				'kind' => 'statuswijziging',
				'message' => 'Status gewijzigd',
				'author' => 'esra',
				'at' => '2026-10-04T09:12:00+02:00',
				'fields' => ['to' => 'Open'],
			], ...$extra]
		);
	}

	public function testAMissingObjectIsAnError(): void {
		$this->parties->method('findUnscoped')->with('obj-1')->willReturn(null);
		$this->seeds->expects($this->never())->method('seed');

		$this->assertSame(['error' => 'no object "obj-1" to give the entry', 'entry' => null], $this->entries->write(self::row()));
	}

	public function testTheEntryIsSeededOnTheObjectWithTheRowsSource(): void {
		$object = $this->object();
		$this->parties->method('findUnscoped')->with('obj-1')->willReturn($object);
		$row = self::row();
		$this->seeds->expects($this->once())->method('seed')
			->with($row->data + ['source' => 'example-set:alpha/status-1'], $object)
			->willReturn('saved-uuid');

		$this->assertSame(['error' => '', 'entry' => ['uuid' => 'saved-uuid', 'object' => 'obj-1']], $this->entries->write($row));
	}

	public function testAFailedSeedIsTheError(): void {
		$this->parties->method('findUnscoped')->willReturn($this->object());
		$this->seeds->method('seed')->willThrowException(new \InvalidArgumentException('No entry kind named x'));

		$this->assertSame(['error' => 'No entry kind named x', 'entry' => null], $this->entries->write(self::row()));
	}

	public function testAnEntryTheSeedsStillHoldIsNotLost(): void {
		$this->seeds->expects($this->once())->method('isSeeded')->with('u-1')->willReturn(true);

		$this->assertFalse($this->entries->lost(['uuid' => 'u-1']));
	}

	public function testAnEntryTheSeedsNoLongerHoldIsLost(): void {
		$this->seeds->method('isSeeded')->willReturn(false);

		$this->assertTrue($this->entries->lost(['uuid' => 'u-1']));
	}

	public function testAFailedLookupCountsAsLost(): void {
		$this->seeds->method('isSeeded')->willThrowException(new \RuntimeException('db down'));

		$this->assertTrue($this->entries->lost(['uuid' => 'u-1']));
	}

	public function testRevertRemovesTheEntryAndReportsAFailure(): void {
		$this->seeds->expects($this->once())->method('unseed')->with('u-1')->willReturn(true);
		$this->assertSame('removed', $this->entries->revert(['uuid' => 'u-1']));

		$failing = $this->createMock(TimelineSeedInterface::class);
		$failing->method('unseed')->willThrowException(new \RuntimeException('db down'));
		$this->seeds = $failing;
		$this->entries = new ExampleSetTimelineEntries(container: $this->containerOf());
		$this->assertSame('failed', $this->entries->revert(['uuid' => 'u-1']));
	}

	public static function refusals(): array {
		$good = ['object' => 'o', 'kind' => 'k', 'message' => 'm', 'at' => '2026-10-04T09:12:00+02:00', 'author' => 'esra'];
		return [
			'fine' => [$good, ''],
			'unknown fields' => [[...$good, 'pinned' => true, 'x' => 1], 'field "pinned", "x" is not a timeline entry field a set may write'],
			'no object' => [[...$good, 'object' => ' '], 'a timeline entry needs the object it is on (object)'],
			'kind not a string' => [[...$good, 'kind' => 3], 'a timeline entry needs a kind (kind)'],
			'no message' => [[...$good, 'message' => ''], 'a timeline entry needs a message (message)'],
			'no moment and no message' => [[...$good, 'message' => '', 'at' => ''], 'a timeline entry needs a message (message)'],
			'foreign author' => [[...$good, 'author' => 'nobody'], '"nobody" is not an account the set creates or adopts'],
			'fields a text' => [[...$good, 'fields' => 'x'], 'fields is an object'],
			'bad moment' => [[...$good, 'at' => 'morgen'], 'at "morgen" is not a date and time'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
	public function testRefusalNamesExactlyWhatIsWrong(array $data, string $expected): void {
		$this->assertSame($expected, $this->entries->refusal($data, ['esra']));
	}
}
