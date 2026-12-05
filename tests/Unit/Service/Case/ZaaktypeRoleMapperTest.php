<?php

/**
 * How a ZGW zaaktype's roltypen land in a case definition draft.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Service\Case\ZaaktypeRoleMapper;
use OCA\OpenRegister\Service\Case\ZaaktypeSkeletonDraft;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ZaaktypeRoleMapper.
 */
class ZaaktypeRoleMapperTest extends TestCase {

	/**
	 * A zaaktype without roltypen leaves the draft untouched.
	 *
	 * @return void
	 */
	public function testNoRolesLeaveTheDraftUntouched(): void {
		foreach ([[], ['roltypen' => []], ['roltypen' => 'geen lijst']] as $zaaktype) {
			$draft = new ZaaktypeSkeletonDraft(settings: ['naam' => 'Vergunning']);
			(new ZaaktypeRoleMapper())->mapRoles(zaaktype: $zaaktype, draft: $draft);

			$this->assertSame(expected: ['naam' => 'Vergunning'], actual: $draft->settings);
			$this->assertSame(expected: [], actual: $draft->result()['report']);
		}
	}//end testNoRolesLeaveTheDraftUntouched()

	/**
	 * The first behandelaar role becomes the draft's behandelaar; every named role is a candidate role.
	 *
	 * @return void
	 */
	public function testTheFirstBehandelaarRoleIsTheBehandelaar(): void {
		$draft = $this->mapped(
			roles: [
				['omschrijving' => ' Vergunningverlener ', 'omschrijvingGeneriek' => 'behandelaar'],
				['omschrijving' => 'Tweede lezer', 'omschrijvingGeneriek' => 'behandelaar'],
				['omschrijving' => 'Aanvrager', 'omschrijvingGeneriek' => 'initiator'],
			]
		);

		$this->assertSame(expected: 'Vergunningverlener', actual: $draft->behandelaar);
		$this->assertSame(
			expected: [
				['role' => 'Vergunningverlener', 'generic' => 'behandelaar'],
				['role' => 'Tweede lezer', 'generic' => 'behandelaar'],
				['role' => 'Aanvrager', 'generic' => 'initiator'],
			],
			actual: $draft->settings['candidateRoles']
		);

		$report = $draft->result()['report'];
		$this->assertSame(expected: ["roltypen 'Vergunningverlener'", 'mapped'], actual: [$report[0]['element'], $report[0]['status']]);
		$this->assertStringContainsString(needle: "a group named 'Vergunningverlener'", haystack: $report[0]['action']);
		$this->assertSame(expected: 'carried', actual: $report[1]['status']);
		$this->assertSame(expected: 'carried', actual: $report[2]['status']);
		$this->assertStringContainsString(needle: "generic designation 'initiator'", haystack: $report[2]['reason']);
	}//end testTheFirstBehandelaarRoleIsTheBehandelaar()

	/**
	 * An unnamed role and a non-object role are reported as unmapped and left out.
	 *
	 * @return void
	 */
	public function testUnnamedAndMalformedRolesAreReported(): void {
		$draft = $this->mapped(roles: [['omschrijving' => '  ', 'omschrijvingGeneriek' => 'behandelaar'], 'niet een object']);

		$this->assertNull(actual: $draft->behandelaar);
		$this->assertSame(expected: [], actual: $draft->settings['candidateRoles']);
		$this->assertSame(
			expected: [
				['element' => 'roltypen[0]', 'status' => 'unmapped', 'reason' => 'No `omschrijving`.', 'action' => 'Name the role.'],
				['element' => 'roltypen[1]', 'status' => 'unmapped', 'reason' => 'Not an object.', 'action' => 'Correct the source document.'],
			],
			actual: $draft->result()['report']
		);
	}//end testUnnamedAndMalformedRolesAreReported()

	/**
	 * A behandelaar already set on the draft is kept.
	 *
	 * @return void
	 */
	public function testAnExistingBehandelaarIsKept(): void {
		$draft              = new ZaaktypeSkeletonDraft(settings: []);
		$draft->behandelaar = 'Eerder';
		$later = ['omschrijving' => 'Later', 'omschrijvingGeneriek' => 'behandelaar'];
		(new ZaaktypeRoleMapper())->mapRoles(zaaktype: ['roltypen' => [$later]], draft: $draft);

		$this->assertSame(expected: 'Eerder', actual: $draft->behandelaar);
		$this->assertSame(expected: 'carried', actual: $draft->result()['report'][0]['status']);
	}//end testAnExistingBehandelaarIsKept()

	/**
	 * A draft after mapping the given roltypen.
	 *
	 * @param array<int, mixed> $roles The roltypen.
	 *
	 * @return ZaaktypeSkeletonDraft
	 */
	private function mapped(array $roles): ZaaktypeSkeletonDraft {
		$draft = new ZaaktypeSkeletonDraft(settings: []);
		(new ZaaktypeRoleMapper())->mapRoles(zaaktype: ['roltypen' => $roles], draft: $draft);

		return $draft;
	}//end mapped()
}//end class
