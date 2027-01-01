<?php

/**
 * DetectionPolicyCoverageTest — an always term or a pattern finding is added only
 * where no detection already covers its span; a pattern finding is covered only by
 * a detection of its own type, an always term by a detection of any type.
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

use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternRunner;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPolicy;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndexCache;
use OCA\OpenRegister\Service\RedactionPolicy\TermDetection;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DetectionPolicy::class)]
#[UsesClass(DetectionPatternRunner::class)]
#[UsesClass(PolicyIndex::class)]
#[UsesClass(TermDetection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyLookup::class)]
final class DetectionPolicyCoverageTest extends TestCase {

	/**
	 * An always term inside a detection is dropped; one touching its end, or elsewhere, is added in bytes.
	 *
	 * @return void
	 */
	public function testAnAlwaysTermIsAddedOnlyWhereNoDetectionCoversIt(): void {
		$text     = 'Jan Jansen, Été in Delft';
		$detected = [['type' => 'PERSON', 'value' => 'Jan Jansen', 'position_start' => 0, 'position_end' => 10]];
		$policy   = new DetectionPolicy(
			$this->cache(patterns: []),
			$this->matcher(
				occurrences: [
					['start' => 4, 'length' => 6, 'text' => 'Jansen', 'entityType' => 'person'],
					['start' => 10, 'length' => 1, 'text' => ',', 'entityType' => null],
					['start' => 19, 'length' => 5, 'text' => 'Delft', 'entityType' => 'location'],
				]
			)
		);

		$result = $policy->apply($detected, $text);

		$this->assertCount(expectedCount: 3, haystack: $result);
		$this->assertSame(expected: $detected[0], actual: $result[0]);
		$this->assertSame(
			expected: ['type' => 'PERSON', 'value' => ',', 'position_start' => 10, 'position_end' => 11, 'confidence' => 1.0, 'source' => 'policy'],
			actual: $result[1]
		);
		// "Été" is two characters of two bytes, so "Delft" starts two bytes later than its character offset.
		$this->assertSame(expected: ['LOCATION', 21, 26], actual: [$result[2]['type'], $result[2]['position_start'], $result[2]['position_end']]);
	}//end testAnAlwaysTermIsAddedOnlyWhereNoDetectionCoversIt()

	/**
	 * A pattern finding is covered by a detection of its own type only.
	 *
	 * @return void
	 */
	public function testAPatternFindingIsCoveredOnlyByItsOwnType(): void {
		$text    = 'Zaak ZK-2026-00412 en ZK-2025-00001';
		$pattern = ['slug' => 'zaaknummer', 'kind' => 'regex', 'pattern' => '\bZK-\d{4}-\d{5}\b', 'entityType' => 'case_number', 'bases' => ['5.1.2e'], 'confidence' => 0.9];
		$policy  = new DetectionPolicy($this->cache(patterns: [$pattern]), $this->matcher(occurrences: []), new DetectionPatternRunner());

		$detected = [
			['type' => 'CASE_NUMBER', 'value' => 'ZK-2026-00412', 'position_start' => 5, 'position_end' => 18],
			['type' => 'PHONE', 'value' => 'ZK-2025-00001', 'position_start' => 22, 'position_end' => 35],
		];

		$result = $policy->apply($detected, $text);

		$this->assertCount(expectedCount: 3, haystack: $result);
		$this->assertSame(expected: 'CASE_NUMBER', actual: $result[2]['type']);
		$this->assertSame(expected: [22, 35], actual: [$result[2]['position_start'], $result[2]['position_end']]);
		$this->assertSame(expected: 'pattern', actual: $result[2]['source']);
	}//end testAPatternFindingIsCoveredOnlyByItsOwnType()

	/**
	 * The cache, serving an empty term index and the given patterns.
	 *
	 * @param array<int, array<string, mixed>> $patterns The organisation's patterns.
	 *
	 * @return PolicyIndexCache
	 */
	private function cache(array $patterns): PolicyIndexCache {
		$cache = $this->createMock(PolicyIndexCache::class);
		$cache->method('index')->willReturn(new PolicyIndex([]));
		$cache->method('patterns')->willReturn($patterns);
		return $cache;
	}//end cache()

	/**
	 * The matcher, finding the given always-term occurrences and matching no rule.
	 *
	 * @param array<int, array<string, mixed>> $occurrences The occurrences, character offsets.
	 *
	 * @return TermRuleMatcher
	 */
	private function matcher(array $occurrences): TermRuleMatcher {
		$matcher = $this->createMock(TermRuleMatcher::class);
		$matcher->method('findAlwaysTerms')->willReturn($occurrences);
		$matcher->method('match')->willReturn(null);
		return $matcher;
	}//end matcher()
}//end class
