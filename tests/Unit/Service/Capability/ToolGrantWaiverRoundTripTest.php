<?php

/**
 * A `#noapproval` waiver survives being persisted in the structured shape and read back.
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
use OCA\OpenRegister\Service\Capability\ToolGrantSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantSet::class)]
#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantResolver::class)]
class ToolGrantWaiverRoundTripTest extends TestCase {

	/**
	 * Persisting a grant list with a waived entry and reading it back keeps the fragment verbatim.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-a-waiver-survives-a-persist-and-read-back
	 *
	 * @return void
	 */
	public function testAWaiverSurvivesAPersistAndReadBack(): void {
		$grants = ['mail.send?to=in:a@x.nl,b@x.nl#noapproval', 'openregister.runFlow#noapproval', 'hydra.finding.get'];

		$stored = ToolGrantSet::fromGrantStrings(ids: $grants)->toStored();
		$back   = ToolGrantSet::fromStored(stored: json_decode(json_encode($stored), true))->toGrantStrings();

		$this->assertEqualsCanonicalizing($grants, $back);

		$resolver = new ToolGrantResolver();
		$sets     = $resolver->waivedConstraintSets(grants: $stored);
		$this->assertArrayHasKey('mail.send', $sets);
		$this->assertArrayHasKey('openregister.runFlow', $sets);
		$this->assertArrayNotHasKey('hydra.finding.get', $sets);
		$this->assertTrue(ToolGrantResolver::waivedBy(alternatives: $sets['mail.send'], arguments: ['to' => 'a@x.nl']));
	}//end testAWaiverSurvivesAPersistAndReadBack()

	/**
	 * A label outside the closed vocabulary is refused by the grant check itself, so the call never reaches dispatch, a credential or the forge.
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-an-out-of-vocabulary-label-is-refused-before-any-forge-contact
	 *
	 * @return void
	 */
	public function testAnOutOfVocabularyLabelIsRefusedBeforeDispatch(): void {
		$grants      = ['openregister.runFlow?flowId=label-write&label=in:bug,ux,needs-input'];
		$constraints = (new ToolGrantResolver())->argumentConstraints(grants: $grants)['openregister.runFlow'];

		$refused = ToolGrantResolver::violationFor(constraintSets: $constraints, arguments: ['flowId' => 'label-write', 'label' => 'admin']);

		$this->assertNotNull($refused);
		$this->assertSame('label', $refused['argument']);
		$this->assertNull(ToolGrantResolver::violationFor(constraintSets: $constraints, arguments: ['flowId' => 'label-write', 'label' => 'bug']));
	}//end testAnOutOfVocabularyLabelIsRefusedBeforeDispatch()
}//end class
