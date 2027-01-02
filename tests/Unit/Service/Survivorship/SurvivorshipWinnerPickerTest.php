<?php

declare(strict_types=1);

/**
 * SurvivorshipWinnerPicker Unit Tests.
 *
 * The winning candidate of one attribute: the highest eligible tier, then on a tie the most
 * recently updated source, compared as a date and not as text. And a record's freshness anchor.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survivorship
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#2.1
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Survivorship;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipRun;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTierPolicy;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipWinnerPicker;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolverInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SurvivorshipWinnerPicker.
 */
class SurvivorshipWinnerPickerTest extends TestCase {

	/**
	 * A run whose tiers rank by their position in the order, low to high.
	 *
	 * @return SurvivorshipRun
	 */
	private function survivorshipRun(): SurvivorshipRun {
		$resolver = $this->createMock(TrustTierResolverInterface::class);
		$resolver->method('tierRank')->willReturnCallback(
			static function (string $tier, array $tierOrder): int {
				$index = array_search($tier, $tierOrder, true);
				if ($index === false) {
					return -1;
				}

				return (int) $index;
			}
		);

		return new SurvivorshipRun(
			policy: new SurvivorshipTierPolicy(
				tierOrder: ['low', 'mid', 'high'],
				defaultTier: 'low',
				discardTier: 'discard',
				anchorField: 'updated'
			),
			trust: new SurvivorshipTrustLookup(
				entityType: 'person',
				trustRows: [],
				trustResolver: $resolver,
				asOf: new DateTimeImmutable('2026-12-26')
			)
		);
	}//end survivorshipRun()

	/**
	 * One option.
	 *
	 * @param string      $value   The value.
	 * @param string      $tier    The trust tier.
	 * @param string|null $updated When the source was last updated.
	 *
	 * @return array<string, mixed>
	 */
	private function option(string $value, string $tier, ?string $updated=null): array {
		return ['value' => $value, 'trustTier' => $tier, 'lastUpdated' => $updated];
	}//end option()

	/**
	 * The highest tier wins whatever its date or position.
	 *
	 * @return void
	 */
	public function testHighestTierWins(): void {
		$options = [
			$this->option('a', 'mid', '2026-12-01'),
			$this->option('b', 'high', '2020-01-01'),
			$this->option('c', 'low', '2026-12-25'),
		];

		$this->assertSame('b', (new SurvivorshipWinnerPicker())->pick($options, $this->survivorshipRun())['value']);
	}//end testHighestTierWins()

	/**
	 * On a tie the most recent date wins, compared as a date: "2026-12-09T23:00:00-05:00" is later
	 * than "2026-12-10T01:00:00+00:00" although it sorts before it as text.
	 *
	 * @return void
	 */
	public function testTieGoesToTheMostRecentDate(): void {
		$options = [
			$this->option('a', 'mid', '2026-12-10T01:00:00+00:00'),
			$this->option('b', 'mid', '2026-12-09T23:00:00-05:00'),
		];

		$this->assertSame('b', (new SurvivorshipWinnerPicker())->pick($options, $this->survivorshipRun())['value']);
	}//end testTieGoesToTheMostRecentDate()

	/**
	 * On a tie with the same date, or a later option without a readable date, the first option stays.
	 *
	 * @return void
	 */
	public function testTieWithoutANewerDateKeepsTheFirst(): void {
		$picker  = new SurvivorshipWinnerPicker();
		$options = [
			$this->option('a', 'mid', '2026-12-10'),
			$this->option('b', 'mid', '2026-12-10'),
			$this->option('c', 'mid', null),
			$this->option('d', 'mid', 'not a date'),
		];

		$this->assertSame('a', $picker->pick($options, $this->survivorshipRun())['value']);
	}//end testTieWithoutANewerDateKeepsTheFirst()

	/**
	 * A dated option displaces an undated one of the same tier.
	 *
	 * @return void
	 */
	public function testDatedBeatsUndatedOnATie(): void {
		$options = [
			$this->option('a', 'low', null),
			$this->option('b', 'low', '2001-01-01'),
		];

		$this->assertSame('b', (new SurvivorshipWinnerPicker())->pick($options, $this->survivorshipRun())['value']);
	}//end testDatedBeatsUndatedOnATie()

	/**
	 * Options of a tier outside the order are not eligible; with none eligible there is no winner.
	 *
	 * @return void
	 */
	public function testIneligibleTiersNeverWin(): void {
		$picker = new SurvivorshipWinnerPicker();

		$this->assertSame(
			'b',
			$picker->pick([$this->option('a', 'discard', '2026-12-25'), $this->option('b', 'low')], $this->survivorshipRun())['value']
		);
		$this->assertNull($picker->pick([$this->option('a', 'discard', '2026-12-25')], $this->survivorshipRun()));
		$this->assertNull($picker->pick([], $this->survivorshipRun()));
	}//end testIneligibleTiersNeverWin()

	/**
	 * The anchor is the record's anchor field as a date; no field, no value or no date gives null.
	 *
	 * @return void
	 */
	public function testTheAnchorIsTheRecordsAnchorDate(): void {
		$picker = new SurvivorshipWinnerPicker();

		$this->assertSame('2026-12-24', $picker->anchorOf(['updated' => '2026-12-24'], 'updated')?->format('Y-m-d'));
		$this->assertNull($picker->anchorOf(['updated' => '2026-12-24', '' => '2026-12-24'], ''));
		$this->assertNull($picker->anchorOf([], 'updated'));
		$this->assertNull($picker->anchorOf(['updated' => 'yesterday-ish'], 'updated'));
	}//end testTheAnchorIsTheRecordsAnchorDate()
}//end class
