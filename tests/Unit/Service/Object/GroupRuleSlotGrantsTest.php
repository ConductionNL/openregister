<?php

/**
 * Direct tests for GroupRuleEntries::slotGrants(): a party-role slot entry grants a caller who holds that role.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\GroupRuleEntries;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class GroupRuleSlotGrantsTest extends TestCase {

	/**
	 * Entries that are not party-role slots grant nothing.
	 *
	 * @return void
	 */
	public function testNonSlotEntriesGrantNothing(): void {
		$entries = $this->entries(null);

		$this->assertFalse(self::slot($entries, 'behandelaar', $this->request('anna'), ['behandelaar']));
		$this->assertFalse(self::slot($entries, ['group' => 'behandelaar'], $this->request('anna'), ['behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => '  '], $this->request('anna'), ['behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => 7], $this->request('anna'), ['7']));
	}

	/**
	 * An anonymous or blank caller holds no role.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsNotGranted(): void {
		$entries = $this->entries(null);

		$this->assertFalse(self::slot($entries, ['partyRole' => 'behandelaar'], $this->request(null), ['behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => 'behandelaar'], $this->request(''), ['behandelaar']));
	}

	/**
	 * The slot's role, trimmed, must be among the caller's held roles, compared exactly.
	 *
	 * @return void
	 */
	public function testTheRoleMustBeHeld(): void {
		$entries = $this->entries(null);

		$this->assertTrue(self::slot($entries, ['partyRole' => ' behandelaar '], $this->request('anna'), ['initiator', 'behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => 'behandelaar'], $this->request('anna'), ['Behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => 'behandelaar'], $this->request('anna'), []));
		$this->assertFalse(self::slot($entries, ['partyRole' => '1e1'], $this->request('anna'), ['10']), 'roles never compare as numbers');
	}

	/**
	 * A missing or empty match clause grants; a malformed one refuses; neither asks the matcher.
	 *
	 * @return void
	 */
	public function testEmptyOrMalformedClause(): void {
		$entries = $this->entries(null);

		$this->assertTrue(self::slot($entries, ['partyRole' => 'behandelaar', 'match' => null], $this->request('anna'), ['behandelaar']));
		$this->assertTrue(self::slot($entries, ['partyRole' => 'behandelaar', 'match' => []], $this->request('anna'), ['behandelaar']));
		$this->assertFalse(self::slot($entries, ['partyRole' => 'behandelaar', 'match' => 'status=open'], $this->request('anna'), ['behandelaar']));
	}

	/**
	 * A match clause is judged against the object's envelope, organisation under @self.
	 *
	 * @return void
	 */
	public function testMatchClauseIsJudgedOnTheObject(): void {
		$entries = $this->entries(
			static function (array $object, array $match): bool {
				return $object === ['status' => 'open', '@self' => ['organisation' => 'org-1']] && $match === ['status' => 'open'];
			}
		);
		$entry = ['partyRole' => 'behandelaar', 'match' => ['status' => 'open']];

		$this->assertTrue(self::slot($entries, $entry, $this->request('anna'), ['behandelaar']));
		$this->assertFalse(
			self::slot($entries, ['partyRole' => 'behandelaar', 'match' => ['status' => 'dicht']], $this->request('anna'), ['behandelaar'])
		);
	}

	/**
	 * The entries over a condition matcher that answers with the callback, or must not be asked.
	 *
	 * @param callable|null $answer The matcher's answer, or null when it must not be asked.
	 *
	 * @return GroupRuleEntries
	 */
	private function entries(?callable $answer): GroupRuleEntries {
		$matcher = $this->createMock(ConditionMatcher::class);
		if ($answer === null) {
			$matcher->expects($this->never())->method('objectMatchesConditions');
		} else {
			$matcher->method('objectMatchesConditions')->willReturnCallback($answer);
		}

		return new GroupRuleEntries($matcher);
	}

	/**
	 * A read request by the given user on an open object of org-1.
	 *
	 * @param string|null $userId The caller.
	 *
	 * @return GroupRuleRequest
	 */
	private function request(?string $userId): GroupRuleRequest {
		return (new GroupRuleRequest(['read' => []], 'read'))
			->forGroup('behandelaars', null)
			->forUser($userId, 'bob')
			->onObject(['status' => 'open'], 'org-1');
	}

	/**
	 * Ask the entries whether a slot entry grants the request to a caller holding these roles.
	 *
	 * @param GroupRuleEntries   $entries   The reader.
	 * @param mixed              $entry     The rule entry.
	 * @param GroupRuleRequest   $request   The question.
	 * @param array<int, string> $heldRoles The roles the caller occupies.
	 *
	 * @return bool
	 */
	private static function slot(GroupRuleEntries $entries, mixed $entry, GroupRuleRequest $request, array $heldRoles): bool {
		return $entries->slotGrants($entry, ['request' => $request, 'heldRoles' => $heldRoles]);
	}
}
