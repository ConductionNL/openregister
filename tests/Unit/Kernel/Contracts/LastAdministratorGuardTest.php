<?php

/**
 * Tests for LastAdministratorGuard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\LastAdministratorGuard;
use PHPUnit\Framework\TestCase;

/**
 * The last administrator of a register or schema stays.
 */
class LastAdministratorGuardTest extends TestCase {

	/**
	 * Removing the only manage group is refused, naming the register.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#scenario-the-last-administrator-stays
	 *
	 * @return void
	 */
	public function testRemovingTheOnlyAdministratorIsRefusedNamingTheRegister(): void {
		$refusal = LastAdministratorGuard::refusal(
			definition: ['kind' => 'register', 'name' => 'Vergunningen', 'stored' => ['manage' => ['beheerders'], 'read' => ['medewerkers']]],
			document: ['authorization' => ['read' => ['medewerkers']]]
		);

		$this->assertNotNull($refusal);
		$this->assertSame('last_administrator', $refusal['reason']);
		$this->assertSame('register', $refusal['kind']);
		$this->assertStringContainsString("register 'Vergunningen'", $refusal['error']);
	}//end testRemovingTheOnlyAdministratorIsRefusedNamingTheRegister()

	/**
	 * An empty list, a null block and an array entry without a group all leave none.
	 *
	 * @return void
	 */
	public function testEveryWayOfLeavingNoneIsRefused(): void {
		$stored = ['manage' => [['group' => 'beheerders']]];
		foreach ([['manage' => []], null, [], ['manage' => [['group' => '']]], ['manage' => ['  ']]] as $incoming) {
			$this->assertNotNull(
				LastAdministratorGuard::refusal(definition: ['kind' => 'schema', 'name' => 'Zaak', 'stored' => $stored], document: ['authorization' => $incoming]),
				'Refused for '.json_encode($incoming)
			);
		}
	}//end testEveryWayOfLeavingNoneIsRefused()

	/**
	 * Replacing, adding or keeping an administrator passes.
	 *
	 * @return void
	 */
	public function testAnEditThatKeepsAnAdministratorPasses(): void {
		$stored = ['manage' => ['beheerders', 'functioneel-beheer']];
		foreach ([['manage' => ['functioneel-beheer']], ['manage' => ['nieuw']], ['manage' => [['group' => 'x']]]] as $incoming) {
			$this->assertNull(
				LastAdministratorGuard::refusal(definition: ['kind' => 'schema', 'name' => 'Zaak', 'stored' => $stored], document: ['authorization' => $incoming])
			);
		}
	}//end testAnEditThatKeepsAnAdministratorPasses()

	/**
	 * An instance that declares no manage rule, or an edit that leaves the block alone, behaves as before.
	 *
	 * @return void
	 */
	public function testNothingDeclaredBehavesAsBefore(): void {
		$cases = [
			[null, ['authorization' => []]],
			[['read' => ['a']], ['authorization' => ['read' => []]]],
			[['manage' => ['a']], ['title' => 'Nieuw']],
		];
		foreach ($cases as [$stored, $document]) {
			$this->assertNull(LastAdministratorGuard::refusal(definition: ['kind' => 'register', 'name' => 'R', 'stored' => $stored], document: $document));
		}
	}//end testNothingDeclaredBehavesAsBefore()
}//end class
