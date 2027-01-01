<?php
/**
 * The Zuiddrecht cast has the alderman for traffic and public space, the
 * sender of the mail that starts the college decision in the Zuiddrecht movie.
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
 * Karin Verbeek, wethouder verkeer en openbare ruimte.
 */
class ZuiddrechtAldermanTest extends TestCase {

	/**
	 * She is an account in the college group and a member of the municipality, with the address her mail comes from.
	 *
	 * @return void
	 */
	public function testTheAldermanIsInTheCast(): void {
		$set    = json_decode((string) file_get_contents(__DIR__.'/../../../../lib/Settings/example-sets/zuiddrecht.json'), true);
		$people = array_column($set['cast']['people'], null, 'key');
		$groups = array_column($set['cast']['groups'], null, 'key');
		$orgs   = array_column($set['cast']['openregisterOrganisations'], null, 'key');

		$alderman = $people['karinverbeek'] ?? [];
		$this->assertSame('karin.verbeek', $alderman['uid'] ?? null);
		$this->assertSame('Karin Verbeek', $alderman['displayName'] ?? null);
		$this->assertSame('karin.verbeek@zuiddrecht.example', $alderman['email'] ?? null);
		$this->assertSame('Wethouder verkeer en openbare ruimte', $alderman['function'] ?? null);
		$this->assertContains('college', $alderman['groups'] ?? []);
		$this->assertSame('zuiddrecht-college', $groups['college']['gid'] ?? null);
		$this->assertContains('karinverbeek', $orgs['gemeente']['members'] ?? []);
	}//end testTheAldermanIsInTheCast()
}//end class
