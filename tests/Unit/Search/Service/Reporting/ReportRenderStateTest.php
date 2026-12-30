<?php

/**
 * ReportRenderState: what one render remembers between sections, and how it settles a section's data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportRenderState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderState::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionKeep::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWithin::class)]
class ReportRenderStateTest extends TestCase {

	/**
	 * A keyed total is remembered, and a later grouped section keeps only the groups at or above it.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md
	 *
	 * @return void
	 */
	public function testAKeptSectionMeasuresItsGroupsAgainstAnEarlierTotal(): void {
		$state    = new ReportRenderState();
		$sections = [
			['type' => 'grouped', 'key' => 'busy', 'keep' => ['atLeast' => 'threshold']],
			['type' => 'total', 'key' => 'threshold'],
		];

		$this->assertSame([1, 0], $state->order(sections: $sections));

		$state->settle(section: $sections[1], data: ['groups' => [['value' => 3]]]);
		$busy = $state->settle(
			section: $sections[0],
			data: ['groups' => [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 3], ['key' => 'c', 'value' => 5]]]
		);

		$this->assertSame(['b', 'c'], array_column($busy['groups'], 'key'));
		$this->assertSame(['within' => 2, 'groups' => 2], $state->sets()['busy']);
		$this->assertSame(['within' => 0, 'groups' => 1], $state->sets()['threshold']);
	}//end testAKeptSectionMeasuresItsGroupsAgainstAnEarlierTotal()

	/**
	 * A section limited to another section keeps only that section's group keys; an unkeyed section is not remembered.
	 *
	 * @return void
	 */
	public function testAWithinSectionIsLimitedToTheKeysOfTheNamedSection(): void {
		$state = new ReportRenderState();
		$state->settle(section: ['type' => 'grouped', 'key' => 'open'], data: ['groups' => [['key' => 'a', 'value' => 1]]]);

		$limited = $state->settle(
			section: ['type' => 'grouped', 'within' => 'open'],
			data: ['groups' => [['key' => 'a', 'value' => 4], ['key' => 'b', 'value' => 9]]]
		);

		$this->assertSame(['a'], array_column($limited['groups'], 'key'));
		$this->assertSame(1, $limited['withinCount']);
		$this->assertSame(['open'], array_keys($state->sets()));
	}//end testAWithinSectionIsLimitedToTheKeysOfTheNamedSection()
}//end class
