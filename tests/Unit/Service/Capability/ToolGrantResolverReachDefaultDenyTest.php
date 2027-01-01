<?php

/**
 * Default-deny on the reach axis in union with the CRUD rule (agent-tool-governance).
 *
 * An agent whose tool list is empty gets every discovered tool that needs no
 * explicit grant. A read tool whose effects leave the instance (reach
 * `external`) needs one; a read tool of reach `self` or `user` does not; and
 * a low reach never un-gates a write or destructive tool.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Capability\ToolReachResolver::class)]
class ToolGrantResolverReachDefaultDenyTest extends TestCase {

	/**
	 * The tools an empty grant list admits: those that need no explicit grant.
	 *
	 * @param array<string, array<string, mixed>> $catalog Descriptors by tool id.
	 *
	 * @return list<string>
	 */
	private static function admittedByDefault(array $catalog): array {
		$admitted = [];
		foreach ($catalog as $id => $descriptor) {
			if (ToolGrantResolver::requiresGrant(id: $id, descriptor: $descriptor) === false) {
				$admitted[] = $id;
			}
		}

		return $admitted;
	}//end admittedByDefault()

	/**
	 * A read tool of external reach is left out of the default set; self and user reads stay in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md
	 */
	public function testAnExternalReachReadToolIsDefaultDenied(): void {
		$catalog = [
			'hermiq.web.search'      => ['scope' => 'read', 'readOnlyHint' => true, 'reach' => 'external'],
			'dossiq.workload.get'    => ['scope' => 'read', 'readOnlyHint' => true, 'reach' => 'self'],
			'pipelinq.lead.search'   => ['scope' => 'read', 'readOnlyHint' => true, 'reach' => 'user'],
		];

		$this->assertSame(['dossiq.workload.get', 'pipelinq.lead.search'], self::admittedByDefault($catalog));
	}//end testAnExternalReachReadToolIsDefaultDenied()

	/**
	 * An external-reach tool named by its exact id is resolved into the agent's set, with no waiver needed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-an-explicitly-granted-external-tool-is-not-gated
	 */
	public function testAnExplicitlyGrantedExternalToolIsResolved(): void {
		$catalog  = [
			['id' => 'hermiq.web.search', 'scope' => 'read', 'readOnlyHint' => true, 'reach' => 'external'],
			['id' => 'dossiq.workload.get', 'scope' => 'read', 'readOnlyHint' => true, 'reach' => 'self'],
		];
		$resolver = new ToolGrantResolver();

		$this->assertSame(['hermiq.web.search'], $resolver->resolve(grants: ['hermiq.web.search'], catalog: $catalog));
		$this->assertSame([], $resolver->resolve(grants: [], catalog: $catalog));
		$this->assertSame([], $resolver->waivedConstraintSets(grants: ['hermiq.web.search']));
	}//end testAnExplicitlyGrantedExternalToolIsResolved()

	/**
	 * A delete-scoped tool of reach `self` still needs a grant, as it did before reach existed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md
	 */
	public function testALowReachDoesNotRelaxTheWriteRule(): void {
		$descriptor = ['scope' => 'delete', 'reach' => 'self'];

		$this->assertTrue(ToolGrantResolver::isWriteOrDestructive('pipelinq.note.remove', $descriptor), 'the pre-reach verdict');
		$this->assertTrue(ToolGrantResolver::requiresGrant(id: 'pipelinq.note.remove', descriptor: $descriptor));
		$this->assertSame([], self::admittedByDefault(['pipelinq.note.remove' => $descriptor]));
	}//end testALowReachDoesNotRelaxTheWriteRule()

	/**
	 * A hint-less two-segment curated tool is gated and left out of the default set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-hint-less-curated-tool-fails-closed
	 */
	public function testAHintLessCuratedToolFailsClosed(): void {
		$descriptor = ['description' => 'a curated tool with no scope or hint'];

		$this->assertTrue(ToolGrantResolver::isWriteOrDestructive('app.thingTool', $descriptor));
		$this->assertTrue(ToolGrantResolver::requiresGrant(id: 'app.thingTool', descriptor: $descriptor));
		$this->assertSame([], self::admittedByDefault(['app.thingTool' => $descriptor]));
		$this->assertSame(['app.thing.get'], self::admittedByDefault(['app.thing.get' => $descriptor]), 'the control: a read-verb id stays in the default set');
	}//end testAHintLessCuratedToolFailsClosed()

	/**
	 * A declared destructiveHint wins over a read verb suffix, and so keeps the tool out of the default set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md
	 */
	public function testADeclaredHintOverridesAConflictingVerbSuffix(): void {
		$descriptor = ['destructiveHint' => true];

		$this->assertFalse(ToolGrantResolver::isWriteOrDestructive('pipelinq.lead.get'), 'the verb alone reads');
		$this->assertTrue(ToolGrantResolver::isWriteOrDestructive('pipelinq.lead.get', $descriptor));
		$this->assertSame([], self::admittedByDefault(['pipelinq.lead.get' => $descriptor]));
	}//end testADeclaredHintOverridesAConflictingVerbSuffix()
}//end class
