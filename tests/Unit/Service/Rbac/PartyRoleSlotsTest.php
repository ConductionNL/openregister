<?php

/**
 * Which party-role slot an authorization entry or block names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\PartyRoleSlots;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
class PartyRoleSlotsTest extends TestCase {

	/**
	 * An entry names its trimmed partyRole; a blank, non-string or absent one, or a non-array entry, names none.
	 *
	 * @return void
	 */
	public function testSlotOf(): void {
		$this->assertSame('behandelaar', PartyRoleSlots::slotOf(['partyRole' => '  behandelaar ']));
		$this->assertSame('initiator', PartyRoleSlots::slotOf(['partyRole' => 'initiator', 'match' => ['x' => 1]]));

		foreach ([['partyRole' => '   '], ['partyRole' => ''], ['partyRole' => 7], ['partyRole' => null], ['group' => 'admin'], 'partyRole', null] as $entry) {
			$this->assertNull(PartyRoleSlots::slotOf($entry), var_export($entry, true));
		}
	}//end testSlotOf()

	/**
	 * Only the entries that name a slot are kept, renumbered; anything not a list is none.
	 *
	 * @return void
	 */
	public function testSlotEntriesOf(): void {
		$entries = [
			'admin',
			['partyRole' => 'behandelaar'],
			['group' => 'staff'],
			['partyRole' => ' '],
			['partyRole' => 'initiator', 'match' => ['status' => 'open']],
		];

		$this->assertSame(
			[['partyRole' => 'behandelaar'], ['partyRole' => 'initiator', 'match' => ['status' => 'open']]],
			PartyRoleSlots::slotEntriesOf($entries)
		);
		$this->assertSame([], PartyRoleSlots::slotEntriesOf('admin'));
		$this->assertSame([], PartyRoleSlots::slotEntriesOf(null));
		$this->assertSame([], PartyRoleSlots::slotEntriesOf(['admin', ['group' => 'staff']]));
	}//end testSlotEntriesOf()

	/**
	 * Per action the distinct slots its rules name, in order; non-rule keys, numeric keys and actions without a slot are left out.
	 *
	 * @return void
	 */
	public function testSlotsNamedIn(): void {
		$block = [
			'read' => [['partyRole' => 'behandelaar'], 'public', ['partyRole' => ' initiator '], ['partyRole' => 'behandelaar']],
			'update' => [['partyRole' => 'behandelaar']],
			'delete' => ['admin'],
			'create' => 'admin',
			'scope' => [['partyRole' => 'scoped']],
			'ownerGroup' => [['partyRole' => 'owner']],
			'roles' => [['partyRole' => 'r']],
			'deny' => [['partyRole' => 'd']],
			'public' => [['partyRole' => 'p']],
			'matrix' => [['partyRole' => 'm']],
			'onUndecidable' => [['partyRole' => 'u']],
			0 => [['partyRole' => 'numeric']],
		];

		$this->assertSame(
			['read' => ['behandelaar', 'initiator'], 'update' => ['behandelaar']],
			PartyRoleSlots::slotsNamedIn($block)
		);
		$this->assertSame([], PartyRoleSlots::slotsNamedIn(null));
		$this->assertSame([], PartyRoleSlots::slotsNamedIn('read'));
		$this->assertSame([], PartyRoleSlots::slotsNamedIn([]));
	}//end testSlotsNamedIn()

	/**
	 * The entry key is the one the resolver reads.
	 *
	 * @return void
	 */
	public function testEntryKey(): void {
		$this->assertSame('partyRole', PartyRoleSlots::ENTRY_KEY);
	}//end testEntryKey()
}//end class
