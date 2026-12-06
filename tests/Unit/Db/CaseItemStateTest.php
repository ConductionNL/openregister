<?php

/**
 * Direct test of which case item states count as entered and terminal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\CaseItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins CaseItem::isEntered() and isInTerminalState() per state.
 */
class CaseItemStateTest extends TestCase {

	/**
	 * Each state and whether it is entered and terminal.
	 *
	 * @return array<string, array{string|null, bool, bool}>
	 */
	public static function states(): array {
		return [
			'available' => [CaseItem::STATE_AVAILABLE, false, false],
			'enabled' => [CaseItem::STATE_ENABLED, true, false],
			'active' => [CaseItem::STATE_ACTIVE, true, false],
			'completed' => [CaseItem::STATE_COMPLETED, true, true],
			'terminated' => [CaseItem::STATE_TERMINATED, true, true],
			'disabled' => [CaseItem::STATE_DISABLED, false, true],
			'unset' => [null, false, false],
		];
	}//end states()

	/**
	 * Available and disabled items were never entered; completed, terminated and disabled are terminal.
	 *
	 * @param string|null $state    The item state.
	 * @param bool        $entered  Whether the item was entered.
	 * @param bool        $terminal Whether the state is terminal.
	 *
	 * @return void
	 */
	#[DataProvider('states')]
	public function testEnteredAndTerminal(?string $state, bool $entered, bool $terminal): void {
		$item = new CaseItem();
		if ($state !== null) {
			$item->setState($state);
		}

		$this->assertSame($entered, $item->isEntered());
		$this->assertSame($terminal, $item->isInTerminalState());
	}//end testEnteredAndTerminal()

	/**
	 * Every declared state is covered above.
	 *
	 * @return void
	 */
	public function testEveryStateIsCovered(): void {
		$covered = array_filter(array_column(self::states(), 0));
		sort($covered);
		$declared = CaseItem::STATES;
		sort($declared);
		$this->assertSame($declared, array_values($covered));
	}//end testEveryStateIsCovered()

	/**
	 * Item key, plan item type and authorization rules serialise under their short names.
	 *
	 * @return void
	 */
	public function testRenamedKeysAndCriteriaDefaults(): void {
		$json = (new CaseItem())->jsonSerialize();
		foreach (['key', 'type', 'authorization'] as $key) {
			$this->assertArrayHasKey($key, $json);
		}

		foreach (['itemKey', 'planItemType', 'authorizationRules'] as $key) {
			$this->assertArrayNotHasKey($key, $json);
		}

		$this->assertSame([], $json['entryCriteria']);
		$this->assertSame([], $json['exitCriteria']);
	}//end testRenamedKeysAndCriteriaDefaults()
}//end class
