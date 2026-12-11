<?php

/**
 * HarvestSourceRules::maxItemsPerRun(): a source's own cap, within one and the ceiling.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\HarvestSourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HarvestSourceRules::class)]
#[UsesClass(Source::class)]
final class HarvestSourceRulesMaxItemsTest extends TestCase {

	private static function source(?int $max): Source {
		$source = new Source();
		$source->setMaxItemsPerRun($max);
		return $source;
	}

	public function testASourceWithoutACapTakesTheDefault(): void {
		$this->assertSame(HarvestPipelineService::DEFAULT_MAX_ITEMS_PER_RUN, HarvestSourceRules::maxItemsPerRun(self::source(null)));
	}

	public function testTheCapIsKeptWithinOneAndTheCeiling(): void {
		$this->assertSame(1, HarvestSourceRules::maxItemsPerRun(self::source(0)));
		$this->assertSame(250, HarvestSourceRules::maxItemsPerRun(self::source(250)));
		$this->assertSame(HarvestPipelineService::MAX_ITEMS_PER_RUN, HarvestSourceRules::maxItemsPerRun(self::source(HarvestPipelineService::MAX_ITEMS_PER_RUN + 1)));
	}
}
