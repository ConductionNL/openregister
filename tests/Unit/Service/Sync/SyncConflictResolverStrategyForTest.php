<?php

/**
 * Unit tests for SyncConflictResolver::strategyFor and the reject outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflict;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which strategy a collision follows: a deleted object, no table, a table hit, a miss and an error.
 */
#[CoversClass(SyncConflictResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflict::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SyncConflictResolverStrategyForTest extends TestCase {

	/**
	 * A source with this strategy and these rules.
	 *
	 * @param string|null $strategy The conflictStrategy.
	 * @param mixed       $rules    The conflictRules.
	 *
	 * @return Source
	 */
	private function source(?string $strategy, mixed $rules): Source {
		$source = $this->createMock(Source::class);
		$source->method('__call')->willReturnMap(
			[
				['getConflictStrategy', [], $strategy],
				['getConflictRules', [], $rules],
			]
		);
		return $source;
	}//end source()

	public function testALocallyDeletedObjectIsAlwaysManual(): void {
		$evaluator = $this->createMock(DecisionTableEvaluator::class);
		$evaluator->expects($this->never())->method('evaluate');

		$source = $this->source(SyncConflictResolver::SOURCE_WINS, ['rules' => []]);

		$this->assertSame(
			SyncConflictResolver::MANUAL,
			(new SyncConflictResolver($evaluator))->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_DELETED, 'externalId' => 'x', 'mapped' => []])
		);
	}//end testALocallyDeletedObjectIsAlwaysManual()

	public function testNoRulesFollowTheSourceStrategyOrSourceWins(): void {
		$evaluator = $this->createMock(DecisionTableEvaluator::class);
		$evaluator->expects($this->never())->method('evaluate');
		$resolver = new SyncConflictResolver($evaluator);

		$edited   = SyncConflictResolver::REASON_LOCAL_EDITED;

		$local    = $this->source(SyncConflictResolver::LOCAL_WINS, null);

		$this->assertSame(SyncConflictResolver::LOCAL_WINS, $resolver->strategyFor($local, ['reason' => $edited, 'externalId' => 'x', 'mapped' => []]));
		$this->assertSame(SyncConflictResolver::SOURCE_WINS, $resolver->strategyFor($this->source(null, []), ['reason' => $edited, 'externalId' => 'x', 'mapped' => []]));
	}//end testNoRulesFollowTheSourceStrategyOrSourceWins()

	public function testAQuotedTableOutputPicksTheStrategyFromDeclaredInputsOnly(): void {
		$evaluator = $this->createMock(DecisionTableEvaluator::class);
		$evaluator->expects($this->once())->method('evaluate')
			->with($this->anything(), ['externalId' => 'ds-1', 'status' => 'open', 'missing' => null])
			->willReturn(['outputs' => ['strategy' => '"reject"']]);
		$rules = ['inputs' => [['name' => 'externalId'], ['name' => 'status'], ['name' => 'missing']]];

		$source = $this->source(SyncConflictResolver::SOURCE_WINS, $rules);

		$this->assertSame(
			SyncConflictResolver::REJECT,
			(new SyncConflictResolver($evaluator))
				->strategyFor($source, ['reason' => SyncConflictResolver::REASON_PRE_EXISTING_CLAIM, 'externalId' => 'ds-1', 'mapped' => ['status' => 'open', 'other' => 1]])
		);
	}//end testAQuotedTableOutputPicksTheStrategyFromDeclaredInputsOnly()

	public function testAnUnknownOutputNoMatchOrErrorFallsBack(): void {
		$rules = ['inputs' => [['name' => 'conflictReason']]];
		foreach ([['outputs' => ['strategy' => 'whatever']], ['outputs' => []], new RuntimeException('bad table')] as $outcome) {
			$evaluator = $this->createMock(DecisionTableEvaluator::class);
			if ($outcome instanceof RuntimeException) {
				$evaluator->method('evaluate')->willThrowException($outcome);
			} else {
				$evaluator->method('evaluate')->willReturn($outcome);
			}

			$source = $this->source(SyncConflictResolver::NEWEST_WINS, $rules);

			$this->assertSame(
				SyncConflictResolver::NEWEST_WINS,
				(new SyncConflictResolver($evaluator))->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_EDITED, 'externalId' => 'x', 'mapped' => []])
			);
		}
	}//end testAnUnknownOutputNoMatchOrErrorFallsBack()

	public function testRejectRefusesTheSourceOnAConflict(): void {
		$conflict = new SyncConflict(localChanged: true, sourceModified: null, localModified: null);

		$outcome  = (new SyncConflictResolver(new DecisionTableEvaluator()))->resolve(SyncConflictResolver::REJECT, $conflict);

		$this->assertSame(SyncConflictResolver::REJECT_SOURCE, $outcome);
	}//end testRejectRefusesTheSourceOnAConflict()
}//end class
