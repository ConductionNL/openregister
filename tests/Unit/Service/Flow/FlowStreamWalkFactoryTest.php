<?php

/**
 * FlowStreamWalkFactory: when a pass gets a stream walk, and with which limits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunStreamStores;
use OCA\OpenRegister\Service\Flow\FlowStreamAdvance;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkFactory;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamWalkFactory::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamAdvance::class)]
final class FlowStreamWalkFactoryTest extends TestCase {

	/**
	 * Stream persistence with all three parts wired.
	 *
	 * @return FlowRunStreamStores The stores.
	 */
	private function wired(): FlowRunStreamStores {
		return new FlowRunStreamStores(
			streamMapper: $this->createMock(FlowStreamMapperInterface::class),
			claims: $this->createMock(FlowPlaceClaims::class),
			commit: $this->createMock(FlowRunCommit::class)
		);
	}//end wired()

	/**
	 * A pass over the given flow document.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 *
	 * @return FlowRunPass The pass.
	 */
	private static function pass(array $flow): FlowRunPass {
		$run = new FlowRun();
		$run->setUuid('run-1');

		return new FlowRunPass(run: $run, flow: $flow, subject: new \stdClass());
	}//end pass()

	/**
	 * The limits a walk was built with.
	 *
	 * @param FlowStreamWalk $walk The walk.
	 *
	 * @return FlowStreamWalkLimits The limits.
	 */
	private static function limitsOf(FlowStreamWalk $walk): FlowStreamWalkLimits {
		return (new ReflectionProperty(FlowStreamWalk::class, 'limits'))->getValue($walk);
	}//end limitsOf()

	/**
	 * Without all three parts there is no walk: the engine walks one in-memory stream.
	 *
	 * @return void
	 */
	public function testMissingPartsGiveNoWalk(): void {
		$full    = $this->wired();
		$partial = [
			'none'      => new FlowRunStreamStores(),
			'no mapper' => new FlowRunStreamStores(claims: $full->claims, commit: $full->commit),
			'no claims' => new FlowRunStreamStores(streamMapper: $full->streamMapper, commit: $full->commit),
			'no commit' => new FlowRunStreamStores(streamMapper: $full->streamMapper, claims: $full->claims),
		];

		foreach ($partial as $label => $streams) {
			$this->assertNull((new FlowStreamWalkFactory(streams: $streams))->walkFor(pass: self::pass([]), advance: null), $label);
		}
	}//end testMissingPartsGiveNoWalk()

	/**
	 * A whole-run walk takes the flow's stream cap, a fresh owner and no single-stream restriction.
	 *
	 * @return void
	 */
	public function testAWholeRunWalkTakesTheFlowsCap(): void {
		$walk = (new FlowStreamWalkFactory(streams: $this->wired()))
			->walkFor(pass: self::pass(['limits' => ['streams' => '4']]), advance: null);

		$this->assertInstanceOf(FlowStreamWalk::class, $walk);
		$this->assertSame('run-1', $walk->run()->getUuid());
		$limits = self::limitsOf($walk);
		$this->assertSame(4, $limits->runCap);
		$this->assertNull($limits->onlyStream);
		$this->assertNull($limits->budget);
		$this->assertNotSame('', $limits->owner);
	}//end testAWholeRunWalkTakesTheFlowsCap()

	/**
	 * A flow without a stream limit leaves the cap to the claims' default.
	 *
	 * @return void
	 */
	public function testNoConfiguredLimitLeavesTheCapOpen(): void {
		$walk = (new FlowStreamWalkFactory(streams: $this->wired()))
			->walkFor(pass: self::pass(['limits' => ['runtime' => 30]]), advance: null);

		$this->assertNull(self::limitsOf($walk)->runCap);
	}//end testNoConfiguredLimitLeavesTheCapOpen()

	/**
	 * Every walk gets its own claim owner, so two passes never share claims.
	 *
	 * @return void
	 */
	public function testEachWalkHasItsOwnOwner(): void {
		$factory = new FlowStreamWalkFactory(streams: $this->wired());

		$this->assertNotSame(
			self::limitsOf($factory->walkFor(pass: self::pass([]), advance: null))->owner,
			self::limitsOf($factory->walkFor(pass: self::pass([]), advance: null))->owner
		);
	}//end testEachWalkHasItsOwnOwner()

	/**
	 * An in-request advance restricts the walk to its one stream and its budget.
	 *
	 * @return void
	 */
	public function testAnAdvanceRestrictsTheWalkToItsStream(): void {
		$walk = (new FlowStreamWalkFactory(streams: $this->wired()))
			->walkFor(pass: self::pass([]), advance: new FlowStreamAdvance(streamId: 'stream-b', budget: 2));

		$this->assertSame('stream-b', self::limitsOf($walk)->onlyStream);
		$this->assertSame(2, self::limitsOf($walk)->budget);
	}//end testAnAdvanceRestrictsTheWalkToItsStream()
}//end class
