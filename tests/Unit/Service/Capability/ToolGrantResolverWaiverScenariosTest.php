<?php

/**
 * Scenario-level tests of the `#noapproval` waiver: a conforming waived invocation
 * is covered, a fragment-free grant list parses exactly as it always did.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agent-capability-reach/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Capability\ToolGrantResolver
 */
class ToolGrantResolverWaiverScenariosTest extends TestCase {

	/**
	 * A granted, waived, argument-conforming invocation is covered by the waiver, so no approval is created.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-a-waived-granted-conforming-invocation-runs-without-an-approval
	 *
	 * @return void
	 */
	public function testAWaivedGrantedConformingInvocationIsCoveredByTheWaiver(): void {
		$resolver = new ToolGrantResolver();
		$grants   = ['mail.send?to=in:a@x.nl,b@x.nl#noapproval'];

		$sets = $resolver->waivedConstraintSets(grants: $grants);

		$this->assertSame(['mail.send'], $resolver->baseToolIds(grants: $grants));
		$this->assertTrue(ToolGrantResolver::waivedBy(alternatives: $sets['mail.send'], arguments: ['to' => 'a@x.nl']));
		$this->assertFalse(ToolGrantResolver::waivedBy(alternatives: $sets['mail.send'], arguments: ['to' => 'c@x.nl']));
		$this->assertFalse(ToolGrantResolver::waivedBy(alternatives: [], arguments: ['to' => 'a@x.nl']));
	}

	/**
	 * A grant list with no fragment resolves to the same ids and constraints as before the waiver existed, and waives nothing.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-an-existing-grant-list-parses-unchanged
	 *
	 * @return void
	 */
	public function testAnExistingGrantListParsesUnchanged(): void {
		$resolver = new ToolGrantResolver();
		$grants   = ['hydra.finding.get', 'openregister.runFlow?flowId=A', 'openregister.runFlow?label=in:bug,ux'];

		$this->assertSame(['hydra.finding.get', 'openregister.runFlow'], $resolver->baseToolIds(grants: $grants));
		$this->assertSame(
			[
				'openregister.runFlow' => [
					['flowId' => ['mode' => 'pin', 'values' => ['A']]],
					['label' => ['mode' => 'set', 'values' => ['bug', 'ux']]],
				],
			],
			$resolver->argumentConstraints(grants: $grants)
		);
		$this->assertSame([], $resolver->waivedConstraintSets(grants: $grants));
	}
}
