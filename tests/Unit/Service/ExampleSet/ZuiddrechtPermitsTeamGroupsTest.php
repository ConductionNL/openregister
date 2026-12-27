<?php
/**
 * The Zuiddrecht cast puts the colleagues launchpad's boards log in with in the
 * case and customer groups, so the set gives them what the tenant script did.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use PHPUnit\Framework\TestCase;

/**
 * The memberships of pieter, marieke and sanne.
 */
class ZuiddrechtPermitsTeamGroupsTest extends TestCase {

	/**
	 * Pieter, Marieke and the colleague Sanne are in Dossiq's staff and handler groups and in Pipelinq's sales group.
	 *
	 * @return void
	 */
	public function testPermitsTeamIsInTheCaseAndCustomerGroups(): void {
		$set    = json_decode((string) file_get_contents(__DIR__.'/../../../../lib/Settings/example-sets/zuiddrecht.json'), true);
		$people = array_column($set['cast']['people'], null, 'key');
		$groups = array_column($set['cast']['groups'], 'gid', 'key');

		$this->assertSame('sanne', $people['sannecollega']['uid'] ?? null);
		foreach (['pieter' => 'pieter', 'mariekejansen' => 'marieke', 'sannecollega' => 'sanne'] as $key => $uid) {
			$this->assertSame($uid, $people[$key]['uid'] ?? null, $key);
			foreach (['dossiq-medewerkers', 'behandelaars', 'sales'] as $group) {
				$this->assertContains($group, (array) ($people[$key]['groups'] ?? []), $key);
				$this->assertSame($group, $groups[$group] ?? null, $group);
			}
		}
	}//end testPermitsTeamIsInTheCaseAndCustomerGroups()
}//end class
