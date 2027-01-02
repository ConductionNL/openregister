<?php

/**
 * MergeFieldDecisions offers a choice per property and turns a decision map into overrides.
 *
 * The engine's own fields (identity, status, source links, golden record,
 * provenance) are never offered. A value the resolver computed is proposed over
 * the survivor's own. A decision map becomes one override per property with the
 * chosen side's value; a map that names an unoffered property, omits an offered
 * one, or names a side other than "from" or "into" is refused with the
 * properties it got wrong.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\MergeDecisionException;
use OCA\OpenRegister\Service\Merge\MergeDecision;
use OCA\OpenRegister\Service\Merge\MergeFieldDecisions;
use OCA\OpenRegister\Service\Merge\MergePair;
use PHPUnit\Framework\TestCase;

final class MergeFieldDecisionsTest extends TestCase {

	private function object(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end object()

	private function pair(): MergePair {
		return new MergePair(
			$this->object('from-uuid', ['name' => 'A', 'city' => 'Utrecht', 'state' => 'active', 'links' => ['s1'], 'golden' => []]),
			$this->object('into-uuid', ['name' => 'B', 'email' => 'b@example.org', 'state' => 'active']),
			null,
			['statusField' => 'state', 'sourceLinkField' => 'links']
		);
	}//end pair()

	private function choices(): array {
		return (new MergeFieldDecisions())->fieldChoices($this->pair(), ['name' => 'Resolved'], ['goldenRecordField' => 'golden']);
	}//end choices()

	public function testOnlyOwnPropertiesAreOfferedAndTheResolverValueIsProposed(): void {
		$choices = $this->choices();

		$this->assertSame(['city', 'email', 'name'], array_keys($choices));
		$this->assertSame(['from' => 'A', 'into' => 'B', 'proposed' => 'Resolved', 'proposedFrom' => 'resolver'], $choices['name']);
		$this->assertSame(['from' => 'Utrecht', 'into' => null, 'proposed' => null, 'proposedFrom' => 'into'], $choices['city']);
	}//end testOnlyOwnPropertiesAreOfferedAndTheResolverValueIsProposed()

	public function testADecisionMapBecomesOneOverridePerProperty(): void {
		$overrides = (new MergeFieldDecisions())->overridesFromDecisions(
			$this->choices(),
			new MergeDecision(decisions: ['name' => 'from', 'city' => 'from', 'email' => 'into'], decidedBy: 'alice', reason: 'checked')
		);

		$this->assertSame(['value' => 'A', 'overriddenBy' => 'alice', 'rationale' => 'checked'], $overrides['name']);
		$this->assertSame('Utrecht', $overrides['city']['value']);
		$this->assertSame('b@example.org', $overrides['email']['value']);
	}//end testADecisionMapBecomesOneOverridePerProperty()

	public function testAMapThatOmitsAnOfferedPropertyIsRefused(): void {
		try {
			(new MergeFieldDecisions())->overridesFromDecisions(
				$this->choices(),
				new MergeDecision(decisions: ['name' => 'from'], decidedBy: 'alice', reason: '')
			);
			$this->fail('An incomplete decision map must be refused.');
		} catch (MergeDecisionException $e) {
			$this->assertSame(['city', 'email'], $e->getProperties());
		}
	}//end testAMapThatOmitsAnOfferedPropertyIsRefused()

	public function testAMapThatNamesAnEngineFieldOrAnUnknownSideIsRefused(): void {
		$decisions = new MergeFieldDecisions();

		try {
			$decisions->overridesFromDecisions(
				$this->choices(),
				new MergeDecision(decisions: ['name' => 'from', 'city' => 'from', 'email' => 'into', 'state' => 'from'], decidedBy: 'alice', reason: '')
			);
			$this->fail('A map naming an engine field must be refused.');
		} catch (MergeDecisionException $e) {
			$this->assertSame(['state'], $e->getProperties());
		}

		try {
			$decisions->overridesFromDecisions(
				$this->choices(),
				new MergeDecision(decisions: ['name' => 'both', 'city' => 'from', 'email' => 'into'], decidedBy: 'alice', reason: '')
			);
			$this->fail('A side other than from or into must be refused.');
		} catch (MergeDecisionException $e) {
			$this->assertSame(['name'], $e->getProperties());
		}
	}//end testAMapThatNamesAnEngineFieldOrAnUnknownSideIsRefused()
}//end class
