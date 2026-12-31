<?php

/**
 * Tests for DestructionListTally: the counts and sources a destruction certificate names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DestructionListTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The certificate's tallies of a destruction list.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionListTally::class)]
class DestructionListTallyTest extends TestCase {

	/**
	 * Objects are counted per schema and classification, in the order each group first appears.
	 *
	 * @return void
	 */
	public function testGroupedBySchemaCountsPerSchemaAndClassification(): void {
		$list = [
			'objects' => [
				['schema' => 'zaak', 'classification' => '1.1'],
				['schema' => 'besluit', 'classification' => '2.3'],
				['schema' => 'zaak', 'classification' => '1.1'],
				['schema' => 'zaak', 'classification' => '2.3'],
			],
		];

		$this->assertSame(
			expected: [
				['schema' => 'zaak', 'classification' => '1.1', 'count' => 2],
				['schema' => 'besluit', 'classification' => '2.3', 'count' => 1],
				['schema' => 'zaak', 'classification' => '2.3', 'count' => 1],
			],
			actual: (new DestructionListTally())->groupedBySchema(destructionList: $list)
		);
	}//end testGroupedBySchemaCountsPerSchemaAndClassification()

	/**
	 * An object without a schema or classification is counted under `unknown`.
	 *
	 * @return void
	 */
	public function testGroupedBySchemaCountsMissingValuesAsUnknown(): void {
		$list = ['objects' => [[], ['schema' => 'zaak'], ['classification' => '1.1'], []]];

		$this->assertSame(
			expected: [
				['schema' => 'unknown', 'classification' => 'unknown', 'count' => 2],
				['schema' => 'zaak', 'classification' => 'unknown', 'count' => 1],
				['schema' => 'unknown', 'classification' => '1.1', 'count' => 1],
			],
			actual: (new DestructionListTally())->groupedBySchema(destructionList: $list)
		);
	}//end testGroupedBySchemaCountsMissingValuesAsUnknown()

	/**
	 * A list without objects has no groups and no sources.
	 *
	 * @return void
	 */
	public function testAListWithoutObjectsHasNoGroupsAndNoSources(): void {
		$tally = new DestructionListTally();

		$this->assertSame(expected: [], actual: $tally->groupedBySchema(destructionList: []));
		$this->assertSame(expected: [], actual: $tally->selectionListSources(destructionList: ['objects' => []]));
	}//end testAListWithoutObjectsHasNoGroupsAndNoSources()

	/**
	 * Each selectielijst source is named once, in first-seen order, and objects without one are skipped.
	 *
	 * @return void
	 */
	public function testSelectionListSourcesAreUniqueAndSkipObjectsWithoutOne(): void {
		$list = [
			'objects' => [
				['selectielijstBron' => 'Selectielijst gemeenten 2020'],
				['schema' => 'zaak'],
				['selectielijstBron' => 'Selectielijst provincies 2019'],
				['selectielijstBron' => 'Selectielijst gemeenten 2020'],
				['selectielijstBron' => null],
			],
		];

		$this->assertSame(
			expected: ['Selectielijst gemeenten 2020', 'Selectielijst provincies 2019'],
			actual: (new DestructionListTally())->selectionListSources(destructionList: $list)
		);
	}//end testSelectionListSourcesAreUniqueAndSkipObjectsWithoutOne()
}//end class
