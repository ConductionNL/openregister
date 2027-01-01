<?php

/**
 * DetectionPolicyIdentifiersTest — the identifiers a detected BSN or KVK number
 * hands the term-rule matcher: its digits, or none when it carries no digit.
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
 * @spec openspec/specs/redaction-policy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\DetectionPolicy;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermDetection;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DetectionPolicy::class)]
#[UsesClass(PolicyIndex::class)]
#[UsesClass(TermDetection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyLookup::class)]
final class DetectionPolicyIdentifiersTest extends TestCase {

	public function testADetectedBsnWithoutDigitsHandsNoIdentifier(): void {
		$index = new PolicyIndex([]);
		$cache = $this->createMock(PolicyIndexCache::class);
		$cache->method('index')->willReturn($index);

		$seen    = [];
		$matcher = $this->createMock(TermRuleMatcher::class);
		$matcher->method('findAlwaysTerms')->willReturn([]);
		$matcher->method('match')->willReturnCallback(
			static function (PolicyIndex $index, TermDetection $detection) use (&$seen) {
				$seen[] = [$detection->entityType, $detection->identifiers];
				return null;
			}
		);

		$detected = [
			['type' => 'BSN', 'value' => 'onbekend', 'position_start' => 0, 'position_end' => 8],
			['type' => 'kvk', 'value' => 'KvK 1234-5678', 'position_start' => 10, 'position_end' => 23],
		];

		$this->assertSame($detected, (new DetectionPolicy($cache, $matcher))->apply($detected, 'onbekend, KvK 1234-5678'));
		$this->assertContains(['BSN', []], $seen);
		$this->assertContains(['KVK', ['kvk' => '12345678']], $seen);
	}//end testADetectedBsnWithoutDigitsHandsNoIdentifier()
}//end class
