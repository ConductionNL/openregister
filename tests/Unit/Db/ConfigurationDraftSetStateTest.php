<?php

/**
 * Direct test of when a configuration draft set is editable and approved.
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

use OCA\OpenRegister\Db\ConfigurationDraftSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ConfigurationDraftSet::isEditable() and isApproved().
 */
class ConfigurationDraftSetStateTest extends TestCase {

	/**
	 * State, approver, and whether the set is editable and approved.
	 *
	 * @return array<string, array{string|null, string|null, bool, bool}>
	 */
	public static function sets(): array {
		return [
			'open' => [ConfigurationDraftSet::STATE_OPEN, null, true, false],
			'approved with an approver' => [ConfigurationDraftSet::STATE_APPROVED, 'carol', false, true],
			'approved without an approver' => [ConfigurationDraftSet::STATE_APPROVED, null, false, false],
			'open with an approver' => [ConfigurationDraftSet::STATE_OPEN, 'carol', true, false],
			'deployed' => [ConfigurationDraftSet::STATE_DEPLOYED, 'carol', false, false],
			'discarded' => [ConfigurationDraftSet::STATE_DISCARDED, null, false, false],
			'unset' => [null, null, false, false],
		];
	}//end sets()

	/**
	 * Only an open set is editable; only an approved set with an approver is approved.
	 *
	 * @param string|null $state      The set state.
	 * @param string|null $approvedBy Who approved it.
	 * @param bool        $editable   Whether it is editable.
	 * @param bool        $approved   Whether it is approved.
	 *
	 * @return void
	 */
	#[DataProvider('sets')]
	public function testEditableAndApproved(?string $state, ?string $approvedBy, bool $editable, bool $approved): void {
		$set = new ConfigurationDraftSet();
		$set->setState($state);
		$set->setApprovedBy($approvedBy);

		$this->assertSame($editable, $set->isEditable());
		$this->assertSame($approved, $set->isApproved());
	}//end testEditableAndApproved()
}//end class
