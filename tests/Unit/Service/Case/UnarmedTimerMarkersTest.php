<?php

/**
 * The markers of plan items whose statutory expiry timer could not be armed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Case\UnarmedTimerMarkers;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * One app-config key per item: marking keeps the first moment, clearing removes it, and listing reads only markers.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\UnarmedTimerMarkers::class)]
class UnarmedTimerMarkersTest extends TestCase {

	/**
	 * A plan item's uuid.
	 */
	private const ITEM = '11111111-2222-3333-4444-555555555555';

	/**
	 * The app config's stored values, key to value.
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	/**
	 * Markers over an in-memory app config.
	 *
	 * @return UnarmedTimerMarkers
	 */
	private function markers(): UnarmedTimerMarkers {
		return new UnarmedTimerMarkers(appConfig: CaseFixtures::memoryAppConfig($this, $this->store));
	}//end markers()

	/**
	 * A first marker stores the moment of the failed arm under the item's own key, as an ISO 8601 moment.
	 *
	 * @return void
	 */
	public function testAddStoresTheMomentUnderTheItemsKey(): void {
		$stored = $this->markers()->add(itemUuid: self::ITEM, now: new DateTimeImmutable('2026-03-01T10:00:00+00:00'));

		$this->assertTrue($stored);
		$this->assertSame(['case_unarmed_' . self::ITEM => '2026-03-01T10:00:00+00:00'], $this->store);
	}//end testAddStoresTheMomentUnderTheItemsKey()

	/**
	 * Marking an item that is already marked keeps the first moment, so how long it has waited stays readable.
	 *
	 * @return void
	 */
	public function testASecondAddKeepsTheFirstMoment(): void {
		$markers = $this->markers();
		$markers->add(itemUuid: self::ITEM, now: new DateTimeImmutable('2026-03-01T10:00:00+00:00'));

		$this->assertTrue($markers->add(itemUuid: self::ITEM, now: new DateTimeImmutable('2026-03-05T10:00:00+00:00')));
		$this->assertSame(['case_unarmed_' . self::ITEM => '2026-03-01T10:00:00+00:00'], $this->store);
	}//end testASecondAddKeepsTheFirstMoment()

	/**
	 * Without a clock the marker holds the real current moment.
	 *
	 * @return void
	 */
	public function testAddWithoutAClockUsesTheRealClock(): void {
		$before = new DateTimeImmutable('-1 second');
		$this->markers()->add(itemUuid: self::ITEM);
		$after = new DateTimeImmutable('+1 second');

		$moment = new DateTimeImmutable($this->store['case_unarmed_' . self::ITEM]);
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $moment->getTimestamp());
		$this->assertLessThanOrEqual($after->getTimestamp(), $moment->getTimestamp());
	}//end testAddWithoutAClockUsesTheRealClock()

	/**
	 * An empty uuid, or one that would make a key longer than app config's 64 characters, is not stored.
	 *
	 * @return void
	 */
	public function testAddRefusesAUuidThatCannotMakeAKey(): void {
		$markers = $this->markers();

		$this->assertFalse($markers->add(itemUuid: ''));
		$this->assertFalse($markers->add(itemUuid: str_repeat('a', 52)));
		$this->assertSame([], $this->store);
	}//end testAddRefusesAUuidThatCannotMakeAKey()

	/**
	 * A uuid that makes a key of exactly 64 characters is still stored.
	 *
	 * @return void
	 */
	public function testAddStoresAKeyOfExactlyTheLongestLength(): void {
		$uuid = str_repeat('a', 51);

		$this->assertTrue($this->markers()->add(itemUuid: $uuid, now: new DateTimeImmutable('2026-03-01T10:00:00+00:00')));
		$this->assertArrayHasKey('case_unarmed_' . $uuid, $this->store);
		$this->assertSame(64, strlen('case_unarmed_' . $uuid));
	}//end testAddStoresAKeyOfExactlyTheLongestLength()

	/**
	 * A failing app config makes add report false instead of throwing, and the false a store returns is passed on.
	 *
	 * @return void
	 */
	public function testAddReportsAFailingStore(): void {
		$throwing = $this->createMock(IAppConfig::class);
		$throwing->method('getValueString')->willThrowException(new RuntimeException('database gone'));
		$this->assertFalse((new UnarmedTimerMarkers(appConfig: $throwing))->add(itemUuid: self::ITEM));

		$refusing = $this->createMock(IAppConfig::class);
		$refusing->method('getValueString')->willReturn('');
		$refusing->expects($this->once())->method('setValueString')
			->with(AppIdentity::APP_ID, 'case_unarmed_' . self::ITEM, $this->isString(), true)
			->willReturn(false);
		$this->assertFalse((new UnarmedTimerMarkers(appConfig: $refusing))->add(itemUuid: self::ITEM));
	}//end testAddReportsAFailingStore()

	/**
	 * Removing clears only that item's marker.
	 *
	 * @return void
	 */
	public function testRemoveClearsOnlyThatItem(): void {
		$markers = $this->markers();
		$other   = '99999999-2222-3333-4444-555555555555';
		$markers->add(itemUuid: self::ITEM, now: new DateTimeImmutable('2026-03-01T10:00:00+00:00'));
		$markers->add(itemUuid: $other, now: new DateTimeImmutable('2026-03-02T10:00:00+00:00'));

		$markers->remove(itemUuid: self::ITEM);

		$this->assertSame([$other => '2026-03-02T10:00:00+00:00'], $markers->all());
	}//end testRemoveClearsOnlyThatItem()

	/**
	 * Removing with a uuid that cannot make a key touches nothing, and a failing delete is swallowed.
	 *
	 * @return void
	 */
	public function testRemoveIgnoresABadUuidAndAFailingDelete(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('deleteKey')
			->with(AppIdentity::APP_ID, 'case_unarmed_' . self::ITEM)
			->willThrowException(new RuntimeException('database gone'));
		$markers = new UnarmedTimerMarkers(appConfig: $config);

		$markers->remove(itemUuid: '');
		$markers->remove(itemUuid: str_repeat('a', 52));
		$markers->remove(itemUuid: self::ITEM);

		$this->addToAssertionCount(1);
	}//end testRemoveIgnoresABadUuidAndAFailingDelete()

	/**
	 * Listing reads only marker keys with something after the prefix, and skips a marker without a moment.
	 *
	 * @return void
	 */
	public function testAllListsOnlyMarkersWithAMoment(): void {
		$this->store = [
			'case_unarmed_' . self::ITEM => '2026-03-01T10:00:00+00:00',
			'case_unarmed_'              => '2026-03-02T10:00:00+00:00',
			'case_unarmed_empty'         => '',
			'other_setting'              => 'on',
		];

		$this->assertSame([self::ITEM => '2026-03-01T10:00:00+00:00'], $this->markers()->all());
	}//end testAllListsOnlyMarkersWithAMoment()

	/**
	 * A failing key list gives no markers, and a marker whose value cannot be read is skipped.
	 *
	 * @return void
	 */
	public function testAllSurvivesAFailingConfig(): void {
		$noKeys = $this->createMock(IAppConfig::class);
		$noKeys->method('getKeys')->willThrowException(new RuntimeException('database gone'));
		$this->assertSame([], (new UnarmedTimerMarkers(appConfig: $noKeys))->all());

		$unreadable = $this->createMock(IAppConfig::class);
		$unreadable->method('getKeys')->willReturn(['case_unarmed_a', 'case_unarmed_b']);
		$unreadable->method('getValueString')->willReturnCallback(
			static function (string $app, string $key): string {
				if ($key === 'case_unarmed_a') {
					throw new RuntimeException('unreadable');
				}

				return '2026-03-01T10:00:00+00:00';
			}
		);
		$this->assertSame(['b' => '2026-03-01T10:00:00+00:00'], (new UnarmedTimerMarkers(appConfig: $unreadable))->all());
	}//end testAllSurvivesAFailingConfig()
}//end class
