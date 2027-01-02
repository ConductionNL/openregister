<?php

/**
 * Unit tests for MergeFieldDecisions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\MergeDecisionException;
use OCA\OpenRegister\Service\Merge\MergeDecision;
use OCA\OpenRegister\Service\Merge\MergeFieldDecisions;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeSchemaConfig;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeFieldDecisions
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeDecision
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 */
final class MergeFieldDecisionsTest extends TestCase {

	private MergeFieldDecisions $decisions;

	protected function setUp(): void {
		$this->decisions = new MergeFieldDecisions(new MergeSchemaConfig($this->createMock(SchemaMapperInterface::class)));
	}//end setUp()

	private function pair(array $from, array $into, ?Schema $schema = null, array $config = []): MergePair {
		$a = new ObjectEntity();
		$a->setUuid("from-1");
		$a->setObject($from);
		$b = new ObjectEntity();
		$b->setUuid("into-1");
		$b->setObject($into);
		return new MergePair($a, $b, $schema, $config);
	}//end pair()

	public function testChoicesOfferEveryPropertyExceptTheMachineryFields(): void {
		$pair = $this->pair(
			['name' => 'A', 'city' => 'X', 'status' => 'open', 'id' => 1, 'goldenRecord' => []],
			['name' => 'B', 'phone' => '1', 'attributeProvenance' => []]
		);
		$choices = $this->decisions->fieldChoices($pair, []);
		$this->assertSame(['city', 'name', 'phone'], array_keys($choices));
	}//end testChoicesOfferEveryPropertyExceptTheMachineryFields()

	public function testChoiceProposesTheResolverValueWhenItHasOne(): void {
		$pair = $this->pair(['name' => 'A', 'city' => 'X'], ['name' => 'B', 'city' => 'Y']);
		$choices = $this->decisions->fieldChoices($pair, ['name' => 'A']);
		$this->assertSame(['from' => 'A', 'into' => 'B', 'proposed' => 'A', 'proposedFrom' => 'resolver'], $choices['name']);
		$this->assertSame(['from' => 'X', 'into' => 'Y', 'proposed' => 'Y', 'proposedFrom' => 'into'], $choices['city']);
	}//end testChoiceProposesTheResolverValueWhenItHasOne()

	public function testConfiguredStatusFieldIsNotOffered(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-merge' => ['statusField' => 'phase']]);
		$pair = $this->pair(['phase' => 'a', 'status' => 'b'], ['phase' => 'c'], $schema, ['statusField' => 'phase']);
		$this->assertSame(['status'], array_keys($this->decisions->fieldChoices($pair, [])));
	}//end testConfiguredStatusFieldIsNotOffered()

	public function testOverridesTakeTheNamedSide(): void {
		$choices = ['name' => ['from' => 'A', 'into' => 'B', 'proposed' => 'B', 'proposedFrom' => 'into']];
		$overrides = $this->decisions->overridesFromDecisions($choices, new MergeDecision(['name' => 'from'], 'ann', 'newer'));
		$this->assertSame(['name' => ['value' => 'A', 'overriddenBy' => 'ann', 'rationale' => 'newer']], $overrides);
	}//end testOverridesTakeTheNamedSide()

	public function testDecisionNamingAnUnofferedPropertyIsRefused(): void {
		$choices = ['name' => ['from' => 'A', 'into' => 'B']];
		try {
			$this->decisions->overridesFromDecisions($choices, new MergeDecision(['name' => 'from', 'zip' => 'into'], 'ann', 'r'));
			$this->fail('expected a refusal');
		} catch (MergeDecisionException $e) {
			$this->assertSame('The decision map names properties this merge does not offer: zip.', $e->getMessage());
		}
	}//end testDecisionNamingAnUnofferedPropertyIsRefused()

	public function testDecisionOmittingAnOfferedPropertyIsRefused(): void {
		$choices = ['a' => ['from' => 1, 'into' => 2], 'b' => ['from' => 1, 'into' => 2]];
		$this->expectException(MergeDecisionException::class);
		$this->expectExceptionMessage('The decision map omits properties this merge offers: b.');
		$this->decisions->overridesFromDecisions($choices, new MergeDecision(['a' => 'from'], 'ann', 'r'));
	}//end testDecisionOmittingAnOfferedPropertyIsRefused()

	public function testDecisionMustNameFromOrInto(): void {
		$choices = ['a' => ['from' => 1, 'into' => 2]];
		$this->expectException(MergeDecisionException::class);
		$this->expectExceptionMessage('A decision must name "from" or "into"; these did not: a.');
		$this->decisions->overridesFromDecisions($choices, new MergeDecision(['a' => 'both'], 'ann', 'r'));
	}//end testDecisionMustNameFromOrInto()
}//end class
