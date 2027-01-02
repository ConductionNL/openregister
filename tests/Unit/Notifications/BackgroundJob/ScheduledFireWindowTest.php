<?php

/**
 * Unit tests for ScheduledFireWindow: the rotating slice of a large schema one scheduled fire handles.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireWindow;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireWindow::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
final class ScheduledFireWindowTest extends TestCase {

	private const CAP = ScheduledFireWindow::MAX_OBJECTS_PER_FIRE;

	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}

	private function window(): ScheduledFireWindow {
		return new ScheduledFireWindow(
			new ScheduledNotificationDelivery(
				$this->createMock(AnnotationNotificationDispatcher::class),
				$this->createMock(NotificationDedupeStateMapper::class),
				$this->appConfig,
				$this->logger
			)
		);
	}

	private function fire(): ScheduledFire {
		$schema = new Schema();
		$schema->setId(7);

		return new ScheduledFire($schema, 'digest', [], new DateTimeImmutable());
	}

	/**
	 * The objects of a schema, as their positions.
	 *
	 * @param int $count How many objects.
	 *
	 * @return list<int> The objects.
	 */
	private static function objects(int $count): array {
		return range(0, ($count - 1));
	}

	public function testTheCapIsFiveThousand(): void {
		$this->assertSame(5000, self::CAP);
	}

	public function testASchemaWithinTheCapIsHandledWholeWithoutTouchingTheCursor(): void {
		$this->appConfig->expects($this->never())->method('getValueString');
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->never())->method('warning');

		$objects = self::objects(self::CAP);
		$this->assertSame($objects, $this->window()->window($this->fire(), $objects));
	}

	public function testALargerSchemaGetsTheSliceAtTheCursorAndAdvancesIt(): void {
		$total = (self::CAP * 2) + 10;
		$this->appConfig->method('getValueString')->with('openregister', 'sched_offset:7:digest', '0')->willReturn((string) self::CAP);
		$this->appConfig->expects($this->once())->method('setValueString')->with('openregister', 'sched_offset:7:digest', (string) (self::CAP * 2));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('schema 7 / "digest" returned '.$total.' objects; processing rotating window [5000, 10000)')
		);

		$slice = $this->window()->window($this->fire(), self::objects($total));

		$this->assertCount(self::CAP, $slice);
		$this->assertSame(self::CAP, $slice[0]);
		$this->assertSame((self::CAP * 2) - 1, $slice[(self::CAP - 1)]);
	}

	public function testTheLastSliceIsShortAndTheCursorWrapsToZero(): void {
		$total = (self::CAP * 2) + 10;
		$this->appConfig->method('getValueString')->willReturn((string) (self::CAP * 2));
		$this->appConfig->expects($this->once())->method('setValueString')->with('openregister', 'sched_offset:7:digest', '0');

		$slice = $this->window()->window($this->fire(), self::objects($total));

		$this->assertSame(range((self::CAP * 2), ($total - 1)), $slice);
	}

	public function testAnOutOfRangeOrUnreadableCursorStartsAtZero(): void {
		$total = self::CAP + 1;
		$this->appConfig->method('getValueString')->willReturnOnConsecutiveCalls('-3', (string) $total);
		$this->appConfig->expects($this->exactly(2))->method('setValueString')->with('openregister', 'sched_offset:7:digest', (string) self::CAP);

		$this->assertSame(0, $this->window()->window($this->fire(), self::objects($total))[0], 'a negative cursor');
		$this->assertSame(0, $this->window()->window($this->fire(), self::objects($total))[0], 'a cursor past the end');
	}

	public function testAThrowingConfigReadStartsAtZero(): void {
		$this->appConfig->method('getValueString')->willThrowException(new RuntimeException('config down'));

		$this->assertSame(0, $this->window()->window($this->fire(), self::objects(self::CAP + 1))[0]);
	}

	public function testAFailedCursorWriteIsLoggedAndTheSliceStillReturned(): void {
		$this->appConfig->method('getValueString')->willReturn('0');
		$this->appConfig->method('setValueString')->willThrowException(new RuntimeException('read-only'));
		$messages = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$slice = $this->window()->window($this->fire(), self::objects(self::CAP + 1));

		$this->assertCount(self::CAP, $slice);
		$this->assertCount(2, $messages);
		$this->assertStringContainsString('failed to persist rotation offset for schema 7 / "digest": read-only', $messages[1]);
	}
}//end class
