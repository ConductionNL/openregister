<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A deletion analysis keeps chain steps and chains that are not text as they are.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\DeletionGraph
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\DeletionGraph;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\DeletionGraph\ReadableDeletionAnalysis;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ReadableDeletionAnalysis::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(DeletionAnalysis::class)]
#[UsesClass(DeletionEffects::class)]
final class ReadableDeletionAnalysisChainShapesTest extends TestCase {

	public function testNonTextStepsAndChainsPassThrough(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->never())->method('find');

		$analysis = new DeletionAnalysis(deletable: true, chainPaths: [[42, null, ['nested']], 'not-a-list']);

		$out = (new ReadableDeletionAnalysis($mapper))->analysisFor(analysis: $analysis);

		$this->assertSame([[42, null, ['nested']], 'not-a-list'], $out->chainPaths);
		$this->assertTrue($out->deletable);
	}//end testNonTextStepsAndChainsPassThrough()
}//end class
