<?php

/**
 * Direct tests of ToolGrantResolver::waivedConstraintSets(): which grant entries a
 * `#noapproval` fragment waives, and with which constraint sets.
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
 * @spec openspec/specs/agent-capability-reach/spec.md#requirement-the-waiver-suppresses-the-approval-gate-and-nothing-else
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantResolver::class)]
class ToolGrantResolverWaivedSetsTest extends TestCase {

	/**
	 * Entries without the fragment contribute nothing; a bare waived id contributes the empty set.
	 *
	 * @return void
	 */
	public function testOnlyWaivedEntriesAreCollected(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'hydra.finding.search',
			'hydra.finding.get#noapproval',
		]);

		$this->assertSame(['hydra.finding.get' => [[]]], $sets);
	}

	/**
	 * Waivers are per entry: two entries for one tool stay two alternatives, the unwaived one is left out.
	 *
	 * @return void
	 */
	public function testWaiversStayPerEntryAndCarryTheirConstraints(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'openregister.runFlow?flowId=A#noapproval',
			'openregister.runFlow?flowId=B',
			'openregister.runFlow?label=in:bug,%20,bug,ux#noapproval',
		]);

		$this->assertSame(
			[
				'openregister.runFlow' => [
					['flowId' => ['mode' => 'pin', 'values' => ['A']]],
					['label' => ['mode' => 'set', 'values' => ['bug', ' ', 'ux']]],
				],
			],
			$sets
		);
	}

	/**
	 * A waived wildcard is dropped, bare or `:write`; a waived exact id beside it is kept.
	 *
	 * @return void
	 */
	public function testAWaivedWildcardIsNeverCollected(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'hydra.finding.*#noapproval',
			'hydra.finding.*:write#noapproval',
			'hydra.finding.delete#noapproval',
		]);

		$this->assertSame(['hydra.finding.delete' => [[]]], $sets);
	}

	/**
	 * An empty query and malformed pairs read as no constraint; non-string and empty entries are skipped.
	 *
	 * @return void
	 */
	public function testEmptyQueriesAndJunkEntries(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'',
			42,
			null,
			'hydra.finding.get?#noapproval',
			'hydra.finding.update?noequals&=x&state=open#noapproval',
		]);

		$this->assertSame(
			[
				'hydra.finding.get'    => [[]],
				'hydra.finding.update' => [['state' => ['mode' => 'pin', 'values' => ['open']]]],
			],
			$sets
		);
	}

	/**
	 * The fragment only counts at the very end of an entry.
	 *
	 * @return void
	 */
	public function testTheFragmentMustEndTheEntry(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'hydra.finding.get#noapproval?state=open',
			'hydra.finding.search#NOAPPROVAL',
		]);

		$this->assertSame([], $sets);
	}

	/**
	 * The collected map is what waives() decides on: the waived flow runs unattended, the other does not.
	 *
	 * @return void
	 */
	public function testTheMapFeedsWaives(): void {
		$sets = (new ToolGrantResolver())->waivedConstraintSets(grants: [
			'openregister.runFlow?flowId=A#noapproval',
			'openregister.runFlow?flowId=B',
		]);

		$this->assertTrue(ToolGrantResolver::waives(waivedSets: $sets, toolId: 'openregister.runFlow', arguments: ['flowId' => 'A']));
		$this->assertFalse(ToolGrantResolver::waives(waivedSets: $sets, toolId: 'openregister.runFlow', arguments: ['flowId' => 'B']));
	}
}
