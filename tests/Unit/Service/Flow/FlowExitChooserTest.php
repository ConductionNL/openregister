<?php

/**
 * A node's exits are chosen by the conditions that hold, then by the output its items are tagged with, then by declaration order.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowExitChooser;
use OCA\OpenRegister\Service\Flow\FlowExitPlaces;
use OCA\OpenRegister\Service\Flow\FlowItemShape;
use OCA\OpenRegister\Service\Flow\FlowNodeExits;
use OCA\OpenRegister\Service\Flow\FlowStepOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowExitChooser
 * @uses   \OCA\OpenRegister\Service\Flow\FlowExitChoice
 * @uses   \OCA\OpenRegister\Service\Flow\FlowExpression
 * @uses   \OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions
 * @uses   \OCA\OpenRegister\Service\Flow\FlowItemShape
 * @uses   \OCA\OpenRegister\Service\Flow\FlowItems
 * @uses   \OCA\OpenRegister\Service\Flow\FlowNodeExits
 * @uses   \OCA\OpenRegister\Service\Flow\FlowStepOutput
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowExitChooserTest extends TestCase {

	private FlowExitPlaces&MockObject $places;

	protected function setUp(): void {
		parent::setUp();
		$this->places = $this->createMock(FlowExitPlaces::class);
	}

	/**
	 * Wire the places mock: the node's declared exits, each exit's target places and its guard.
	 *
	 * @param array<int, array<string, mixed>> $exits   Declared exits ({id, optional guard}).
	 * @param array<string, array<int, string>> $targets Target places per exit id.
	 */
	private function chooser(array $exits, array $targets): FlowExitChooser {
		$this->places->method('stepFor')->willReturn(['exits' => $exits]);
		$this->places->method('placesForExit')->willReturnCallback(
			static fn ($nodeExits, string $exitId): array => ($targets[$exitId] ?? [])
		);
		$this->places->method('guardOf')->willReturnCallback(
			static fn (array $exit): ?array => ($exit['guard'] ?? null)
		);

		return new FlowExitChooser($this->places);
	}

	private static function exits(): FlowNodeExits {
		return new FlowNodeExits(flow: [], nodeId: 'route', candidates: ['fallback']);
	}

	private static function item(?string $output = null): array {
		return ($output === null) ? ['title' => 'x'] : [FlowItemShape::OUTPUT => $output, 'title' => 'x'];
	}

	public function testATagIsRecordedForEveryRoutedItem(): void {
		$chooser = $this->chooser([], []);

		$this->assertSame(['a' => true, 'b' => true], $chooser->routedTags([self::item('a'), self::item(), self::item('b'), self::item('a')]));
		$this->assertSame([], $chooser->routedTags([self::item(), self::item('')]));
	}

	public function testANodeWithoutDeclaredExitsTakesItsCandidates(): void {
		$chooser = $this->chooser([], []);

		$this->assertSame(['fallback'], $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([self::item()])));
	}

	public function testAConditionThatHoldsWinsOverDeclarationOrder(): void {
		$chooser = $this->chooser(
			[
				['id' => 'plain'],
				['id' => 'big', 'guard' => ['>' => [['var' => 'json.amount'], 100]]],
			],
			['plain' => ['p-plain'], 'big' => ['p-big']]
		);

		$taken = $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([['json' => ['amount' => 500]]]));

		$this->assertSame(['p-big'], $taken);
	}

	public function testAConditionThatFailsFallsBackToTheFirstUnconditionedExit(): void {
		$chooser = $this->chooser(
			[
				['id' => 'big', 'guard' => ['>' => [['var' => 'json.amount'], 100]]],
				['id' => 'plain'],
				['id' => 'other'],
			],
			['big' => ['p-big'], 'plain' => ['p-plain'], 'other' => ['p-other']]
		);

		$taken = $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([['json' => ['amount' => 5]]]));

		$this->assertSame(['p-plain'], $taken);
	}

	public function testAnItemTaggedForAnExitTakesThatExitNotTheFirst(): void {
		$chooser = $this->chooser(
			[['id' => 'first'], ['id' => 'second']],
			['first' => ['p-first'], 'second' => ['p-second']]
		);

		$this->assertSame(['p-second'], $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([self::item('second')])));
	}

	public function testAnItemMayBeTaggedForATargetPlaceInsteadOfTheExitId(): void {
		$chooser = $this->chooser(
			[['id' => 'first'], ['id' => 'second']],
			['first' => ['p-first'], 'second' => ['p-second']]
		);

		$this->assertSame(['p-second'], $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([self::item('p-second')])));
	}

	public function testItemsTaggedForTwoExitsTakeBothOnce(): void {
		$chooser = $this->chooser(
			[['id' => 'first'], ['id' => 'second'], ['id' => 'third']],
			['first' => ['p-first'], 'second' => ['p-second'], 'third' => ['p-third']]
		);

		$taken = $chooser->normalExitsTaken(
			self::exits(),
			new FlowStepOutput([self::item('first'), self::item('third'), self::item('first')])
		);

		$this->assertSame(['p-first', 'p-third'], $taken);
	}

	public function testExitsWithoutTargetsAreNeverTaken(): void {
		$chooser = $this->chooser([['id' => 'dead'], ['id' => 'live']], ['live' => ['p-live']]);

		$this->assertSame(['p-live'], $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([self::item()])));
	}

	public function testWhenNoExitHasTargetsNothingIsTaken(): void {
		$chooser = $this->chooser([['id' => 'dead']], []);

		$this->assertSame([], $chooser->normalExitsTaken(self::exits(), new FlowStepOutput([self::item()])));
	}
}
