<?php

/**
 * Tests for ReadRuleRequests::bypassesRules: who reads without a rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Audit\ReadRuleRequests;
use PHPUnit\Framework\TestCase;

/**
 * An administrator and the object's owner read without a rule; anyone else, and a caller
 * who is not signed in, needs one.
 */
final class ReadRuleRequestsBypassTest extends TestCase {

	/**
	 * An object owned by the given user.
	 *
	 * @param string|null $owner The owner.
	 *
	 * @return ObjectEntityInterface
	 */
	private function object(?string $owner): ObjectEntityInterface {
		$object = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$object->method('getOwner')->willReturn($owner);
		return $object;
	}//end object()

	/**
	 * The administrator bypasses the rules, by flag or by the admin group.
	 *
	 * @return void
	 */
	public function testAnAdministratorBypassesTheRules(): void {
		$byFlag  = new ReadRuleRequests(caller: new ReadRuleCaller(userId: 'anna', groups: [], administrator: true), object: $this->object(owner: 'jan'));
		$byGroup = new ReadRuleRequests(caller: new ReadRuleCaller(userId: 'anna', groups: ['admin']), object: $this->object(owner: 'jan'));

		$this->assertTrue(condition: $byFlag->bypassesRules());
		$this->assertTrue(condition: $byGroup->bypassesRules());
	}//end testAnAdministratorBypassesTheRules()

	/**
	 * The object's owner bypasses the rules; another user does not.
	 *
	 * @return void
	 */
	public function testTheOwnerBypassesTheRulesAndAnotherUserDoesNot(): void {
		$owner = new ReadRuleRequests(caller: new ReadRuleCaller(userId: 'jan', groups: ['redactie'], administrator: false), object: $this->object(owner: 'jan'));
		$other = new ReadRuleRequests(caller: new ReadRuleCaller(userId: 'piet', groups: ['redactie'], administrator: false), object: $this->object(owner: 'jan'));

		$this->assertTrue(condition: $owner->bypassesRules());
		$this->assertFalse(condition: $other->bypassesRules());
	}//end testTheOwnerBypassesTheRulesAndAnotherUserDoesNot()

	/**
	 * A caller who is not signed in never bypasses, not even for an object without an owner.
	 *
	 * @return void
	 */
	public function testACallerWhoIsNotSignedInDoesNotBypass(): void {
		$anonymous = new ReadRuleRequests(caller: new ReadRuleCaller(userId: null, groups: ['admin'], administrator: true), object: $this->object(owner: null));

		$this->assertFalse(condition: $anonymous->bypassesRules());
	}//end testACallerWhoIsNotSignedInDoesNotBypass()
}//end class
