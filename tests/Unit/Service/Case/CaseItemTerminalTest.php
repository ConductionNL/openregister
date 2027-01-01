<?php

/**
 * Unit tests for CaseItemTerminal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CaseItemTerminal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The timer subject and the timer change for a plan item that reached a terminal state.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseItemTerminal::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef::class)]
class CaseItemTerminalTest extends TestCase {

	private static function item(?string $uuid, ?string $key, ?string $state): CaseItem {
		$item = new CaseItem();
		$item->setUuid($uuid);
		$item->setItemKey($key);
		$item->setState($state);

		return $item;
	}

	public function testTheSubjectIsTheItemUnderTheGivenType(): void {
		$subject = (new CaseItemTerminal(item: self::item('item-1', 'review', 'completed'), subjectType: 'case-item', actor: 'alice'))->subject();

		$this->assertSame('case-item', $subject->type);
		$this->assertSame('item-1', $subject->uuid);
	}

	public function testTheChangeNamesTheItemAndItsStateAndCarriesTheActor(): void {
		$change = (new CaseItemTerminal(item: self::item('item-1', 'review', 'terminated'), subjectType: 'case-item', actor: 'alice'))->change();

		$this->assertSame("Plan item 'review' is terminated.", $change->reason);
		$this->assertSame('alice', $change->actor);
		$this->assertNull($change->now);
	}

	public function testAnItemWithoutUuidKeyOrStateGivesEmptyStringsRatherThanAnError(): void {
		$terminal = new CaseItemTerminal(item: self::item(null, null, null), subjectType: 'case-item', actor: 'system');

		$this->assertSame('', $terminal->subject()->uuid);
		$this->assertSame("Plan item '' is .", $terminal->change()->reason);
	}
}//end class
