<?php

/**
 * JourneyRepeatItemTarget: the register and schema one repeated item goes to, and the write it becomes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Form\JourneyListItem;
use OCA\OpenRegister\Service\Form\JourneyRepeatItem;
use OCA\OpenRegister\Service\Form\JourneyRepeatItemTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItemTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyListItem::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItem::class)]
final class JourneyRepeatItemTargetTest extends TestCase {

	/**
	 * Without targets an item goes to the write's own register and schema.
	 *
	 * @return void
	 */
	public function testWithoutTargetsTheWritesOwnDestination(): void {
		$target = (new JourneyRepeatItemTarget())->targetOf(write: ['register' => 'r', 'schema' => 'line'], item: ['kind' => 'a']);

		$this->assertSame(['register' => 'r', 'schema' => 'line'], $target);
	}//end testWithoutTargetsTheWritesOwnDestination()

	/**
	 * The item's targetBy answer picks the target; an unknown, non-scalar or schemaless one gives none.
	 *
	 * @return void
	 */
	public function testTheTargetByAnswerPicksTheTarget(): void {
		$write  = [
			'targetBy' => 'kind',
			'targets'  => [
				'car'  => ['register' => 'r', 'schema' => 'vehicle', 'typeValue' => 'car'],
				'none' => ['register' => 'r', 'schema' => ' '],
			],
		];
		$target = new JourneyRepeatItemTarget();

		$this->assertSame('vehicle', $target->targetOf(write: $write, item: ['kind' => 'car'])['schema']);
		$this->assertNull($target->targetOf(write: $write, item: ['kind' => 'boat']));
		$this->assertNull($target->targetOf(write: $write, item: ['kind' => ['car']]));
		$this->assertNull($target->targetOf(write: $write, item: ['kind' => 'none']));
	}//end testTheTargetByAnswerPicksTheTarget()

	/**
	 * An item's write drops the repeat keys, takes the target, and fixes the type value and the bundle ids.
	 *
	 * @return void
	 */
	public function testTheItemsWrite(): void {
		$repeat = new JourneyRepeatItem(
			name: 'line-1',
			write: [
				'as'           => 'line',
				'forEach'      => 'lines',
				'targetBy'     => 'kind',
				'targets'      => [],
				'typeProperty' => 'type',
				'bundle'       => 'bundle',
				'register'     => 'old',
				'schema'       => 'old',
				'mapping'      => [
					'fields' => ['amount' => 'item.amount'],
					'fixed'  => ['request' => ['$write' => 'bundle'], 'other' => ['$write' => 'missing'], 'note' => 'as is'],
				],
			],
			item: new JourneyListItem(index: 1, values: ['kind' => 'car']),
			ids: ['bundle' => 'uuid-b']
		);

		$write = (new JourneyRepeatItemTarget())->itemWrite(repeat: $repeat, target: ['register' => 'r', 'schema' => 'vehicle', 'typeValue' => 'car']);

		$this->assertSame(
			[
				'as'       => 'line-1',
				'register' => 'r',
				'schema'   => 'vehicle',
				'mapping'  => [
					'fields' => ['amount' => 'item.amount'],
					'fixed'  => ['request' => 'uuid-b', 'other' => ['$write' => 'missing'], 'note' => 'as is', 'type' => 'car'],
				],
			],
			$write
		);
	}//end testTheItemsWrite()

	/**
	 * Without fixed values, a type property or a type value, the mapping gets no fixed part.
	 *
	 * @return void
	 */
	public function testNoFixedPartWhenThereIsNothingToFix(): void {
		$repeat = new JourneyRepeatItem(
			name: 'x',
			write: ['mapping' => ['fields' => []], 'typeProperty' => 'type'],
			item: new JourneyListItem(index: 0, values: []),
			ids: []
		);

		$write = (new JourneyRepeatItemTarget())->itemWrite(repeat: $repeat, target: ['register' => 'r', 'schema' => 's']);

		$this->assertSame(['fields' => []], $write['mapping']);
	}//end testNoFixedPartWhenThereIsNothingToFix()
}//end class
