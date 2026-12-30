<?php

/**
 * PolicyIndexCache: the policy index and detection patterns are built once and rebuilt after an invalidation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use DateTimeImmutable;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex::class)]
class PolicyIndexCacheTest extends TestCase {

	private function clock(): ClockInterface {
		$clock = $this->createMock(ClockInterface::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-12-30T12:00:00+00:00'));
		return $clock;
	}

	public function testTheIndexIsBuiltOnceFromTheSourceAndReused(): void {
		$source = $this->createMock(TermRuleSourceInterface::class);
		$source->expects($this->once())->method('termRuleObjects')->willReturn([]);
		$cache = new PolicyIndexCache($source, $this->clock());

		$this->assertFalse($cache->isBuilt());
		$first = $cache->index();
		$this->assertSame($first, $cache->index());
		$this->assertTrue($cache->isBuilt());
	}

	public function testInvalidateMakesTheNextReadRebuild(): void {
		$source = $this->createMock(TermRuleSourceInterface::class);
		$source->expects($this->exactly(2))->method('termRuleObjects')->willReturn([]);
		$cache = new PolicyIndexCache($source, $this->clock());

		$first = $cache->index();
		$cache->invalidate();
		$this->assertFalse($cache->isBuilt());
		$this->assertNotSame($first, $cache->index());
	}

	public function testPatternsAreEmptyWithoutAPatternSource(): void {
		$cache = new PolicyIndexCache($this->createMock(TermRuleSourceInterface::class), $this->clock());

		$this->assertSame([], $cache->patterns());
		$this->assertTrue($cache->isBuilt());
	}

	public function testPatternsTakeTheirSlugAndUuidFromTheMetadataWhenMissing(): void {
		$patternSource = $this->createMock(DetectionPatternSourceInterface::class);
		$patternSource->expects($this->once())->method('detectionPatternObjects')->willReturn(
			[
				['name' => 'bsn', '@self' => ['slug' => 'bsn-pattern', 'uuid' => 'u-1']],
				['name' => 'iban', 'slug' => 'own-slug', '@self' => ['slug' => 'ignored', 'uuid' => 'u-2']],
				['name' => 'plain'],
				['name' => 'odd', '@self' => ['slug' => 5]],
			]
		);
		$cache = new PolicyIndexCache($this->createMock(TermRuleSourceInterface::class), $this->clock(), $patternSource);

		$patterns = $cache->patterns();

		$this->assertSame('bsn-pattern', $patterns[0]['slug']);
		$this->assertSame('u-1', $patterns[0]['uuid']);
		$this->assertSame('own-slug', $patterns[1]['slug']);
		$this->assertSame('u-2', $patterns[1]['uuid']);
		$this->assertSame(['name' => 'plain'], $patterns[2]);
		$this->assertArrayNotHasKey('slug', $patterns[3]);
		$this->assertSame($patterns, $cache->patterns());
	}

	public function testInvalidateMakesTheNextPatternReadAskTheSourceAgain(): void {
		$patternSource = $this->createMock(DetectionPatternSourceInterface::class);
		$patternSource->expects($this->exactly(2))->method('detectionPatternObjects')->willReturn([['name' => 'bsn']]);
		$cache = new PolicyIndexCache($this->createMock(TermRuleSourceInterface::class), $this->clock(), $patternSource);

		$cache->patterns();
		$cache->invalidate();

		$this->assertFalse($cache->isBuilt());
		$this->assertSame([['name' => 'bsn']], $cache->patterns());
	}
}
