<?php

/**
 * CredentialGrantPass: why a share entry needs no grant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\CredentialGrantPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sharing\CredentialGrantPass::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class CredentialGrantPassTest extends TestCase {

	/**
	 * A pass owned by alice, with group:staff already granted.
	 *
	 * @return CredentialGrantPass
	 */
	private function pass(): CredentialGrantPass {
		return new CredentialGrantPass(credential: new ObjectEntity(), owner: 'alice', present: ['group:staff' => true], apply: true);
	}//end pass()

	/**
	 * An entry naming the owner is skipped.
	 *
	 * @return void
	 */
	public function testTheOwnerIsSkipped(): void {
		$this->assertSame('skipped: names the owner', $this->pass()->skipReason(entry: ['type' => 'user', 'id' => 'alice', 'permission' => null]));
	}//end testTheOwnerIsSkipped()

	/**
	 * A group that happens to share the owner's id is not the owner.
	 *
	 * @return void
	 */
	public function testAGroupWithTheOwnersIdIsNotTheOwner(): void {
		$this->assertSame('', $this->pass()->skipReason(entry: ['type' => 'group', 'id' => 'alice', 'permission' => null]));
	}//end testAGroupWithTheOwnersIdIsNotTheOwner()

	/**
	 * A principal already granted is reported present.
	 *
	 * @return void
	 */
	public function testAGrantedPrincipalIsPresent(): void {
		$this->assertSame(
			'present: a grant to this principal exists',
			$this->pass()->skipReason(entry: ['type' => 'group', 'id' => 'staff', 'permission' => null])
		);
	}//end testAGrantedPrincipalIsPresent()

	/**
	 * Anybody else needs a grant.
	 *
	 * @return void
	 */
	public function testAnyoneElseNeedsAGrant(): void {
		$this->assertSame('', $this->pass()->skipReason(entry: ['type' => 'user', 'id' => 'bob', 'permission' => null]));
	}//end testAnyoneElseNeedsAGrant()
}//end class
