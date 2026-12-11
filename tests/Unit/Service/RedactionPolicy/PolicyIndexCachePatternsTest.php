<?php

/**
 * PolicyIndexCachePatternsTest — the detection patterns the cache hands out,
 * with the slug and uuid lifted from `@self` where the object has a usable one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

#[CoversClass(PolicyIndexCache::class)]
final class PolicyIndexCachePatternsTest extends TestCase {

	public function testAPatternWhoseSelfIsNotAMapIsHandedOutUnchanged(): void {
		$patterns = $this->createMock(DetectionPatternSourceInterface::class);
		$patterns->expects($this->once())->method('detectionPatternObjects')->willReturn(
			[
				['name' => 'BSN', '@self' => 'broken'],
				['name' => 'IBAN', '@self' => ['slug' => 'iban', 'uuid' => 'u-1']],
			]
		);

		$cache = new PolicyIndexCache($this->createMock(TermRuleSourceInterface::class), $this->createMock(ClockInterface::class), $patterns);

		$this->assertSame(
			[
				['name' => 'BSN', '@self' => 'broken'],
				['name' => 'IBAN', '@self' => ['slug' => 'iban', 'uuid' => 'u-1'], 'slug' => 'iban', 'uuid' => 'u-1'],
			],
			$cache->patterns()
		);
		$cache->patterns();
	}//end testAPatternWhoseSelfIsNotAMapIsHandedOutUnchanged()
}//end class
