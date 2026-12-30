<?php

/**
 * A `#noapproval` waiver suppresses the approval gate and widens nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The waiver's bounds, asked of the resolver the invoker asks.
 */
#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantResolver::class)]
class ToolGrantResolverWaiverBoundsTest extends TestCase {

	/**
	 * A catalogue of two exact tools.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function catalog(): array {
		return [
			['mcpId' => 'hermiq.mail.send', 'name' => 'hermiq_mail_send'],
			['mcpId' => 'hermiq.mail.purge', 'name' => 'hermiq_mail_purge'],
		];
	}//end catalog()

	/**
	 * A waiver on tool A neither grants nor waives tool B.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-a-waiver-does-not-make-an-ungranted-tool-runnable
	 *
	 * @return void
	 */
	public function testAWaiverDoesNotMakeAnUngrantedToolRunnable(): void {
		$resolver = new ToolGrantResolver();
		$grants   = ['hermiq.mail.send#noapproval'];

		$resolved = $resolver->resolve(grants: $grants, catalog: self::catalog());
		$this->assertSame(['hermiq.mail.send'], $resolved);
		$this->assertNotContains('hermiq.mail.purge', $resolved);

		$waived = $resolver->waivedConstraintSets(grants: $grants);
		$this->assertFalse(ToolGrantResolver::waives(waivedSets: $waived, toolId: 'hermiq.mail.purge', arguments: []));
		$this->assertTrue(ToolGrantResolver::waives(waivedSets: $waived, toolId: 'hermiq.mail.send', arguments: []));
	}//end testAWaiverDoesNotMakeAnUngrantedToolRunnable()

	/**
	 * A waived closed set still refuses a value outside it, and the waiver does not cover that call.
	 *
	 * The invoker's grant_constraint_violated refusal lives in the consuming app; this pins the resolver half.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#requirement-the-waiver-suppresses-the-approval-gate-and-nothing-else
	 *
	 * @return void
	 */
	public function testAWaiverDoesNotRelaxAnArgumentConstraint(): void {
		$resolver = new ToolGrantResolver();
		$grants   = ['hermiq.mail.send?to=in:a@example.com,b@example.com#noapproval'];

		$constraints = ($resolver->argumentConstraints(grants: $grants)['hermiq.mail.send'] ?? []);
		$this->assertNotSame([], $constraints, 'the waived entry still carries its constraint');

		$violation = ToolGrantResolver::violationFor(constraintSets: $constraints, arguments: ['to' => 'c@example.com']);
		$this->assertNotNull($violation);
		$this->assertSame('to', $violation['argument']);
		$this->assertSame(['a@example.com', 'b@example.com'], $violation['values']);
		$this->assertNull(ToolGrantResolver::violationFor(constraintSets: $constraints, arguments: ['to' => 'a@example.com']));

		$waived = $resolver->waivedConstraintSets(grants: $grants);
		$this->assertFalse(ToolGrantResolver::waives(waivedSets: $waived, toolId: 'hermiq.mail.send', arguments: ['to' => 'c@example.com']));
		$this->assertTrue(ToolGrantResolver::waives(waivedSets: $waived, toolId: 'hermiq.mail.send', arguments: ['to' => 'b@example.com']));
	}//end testAWaiverDoesNotRelaxAnArgumentConstraint()
}//end class
