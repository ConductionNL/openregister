<?php

/**
 * Unit tests for SyncConflictResolver over a conflictRules table whose
 * strategy output is not a string.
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

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A table output that is no string picks nothing, so the source's own strategy holds.
 */
#[CoversClass(SyncConflictResolver::class)]
final class SyncConflictResolverRuleOutputTest extends TestCase {

	public function testANonStringStrategyOutputFallsBackToTheSourceStrategy(): void {
		$evaluator = $this->createMock(DecisionTableEvaluator::class);
		$evaluator->expects($this->once())->method('evaluate')
			->with($this->anything(), ['conflictReason' => SyncConflictResolver::REASON_LOCAL_EDITED])
			->willReturn(['outputs' => ['strategy' => ['reject']]]);

		$source = $this->createMock(Source::class);
		$source->method('__call')->willReturnMap(
			[
				['getConflictStrategy', [], SyncConflictResolver::LOCAL_WINS],
				['getConflictRules', [], ['inputs' => [['name' => 'conflictReason'], ['name' => ''], 'junk']]],
			]
		);

		$this->assertSame(
			SyncConflictResolver::LOCAL_WINS,
			(new SyncConflictResolver($evaluator))->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_EDITED, 'externalId' => 'ds-1', 'mapped' => ['title' => 'A']])
		);
	}//end testANonStringStrategyOutputFallsBackToTheSourceStrategy()
}//end class
