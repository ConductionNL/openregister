<?php

/**
 * The zeroed count block an erasure preview starts from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The empty block has one zero per bucket per kind, in the order a person reads them.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket::class)]
final class ErasureBucketCountsTest extends TestCase {

	/**
	 * Every bucket carries every count kind, each at zero.
	 *
	 * @return void
	 */
	public function testEveryBucketHoldsEveryKindAtZero(): void {
		$counts = ErasureBucket::emptyCounts();

		$this->assertSame(expected: ErasureBucket::BUCKETS, actual: array_keys($counts));
		foreach ($counts as $kinds) {
			$this->assertSame(expected: ErasureBucket::KINDS, actual: array_keys($kinds));
			$this->assertSame(expected: [0, 0, 0, 0], actual: array_values($kinds));
		}
	}//end testEveryBucketHoldsEveryKindAtZero()

	/**
	 * A caller can raise one count without touching the others.
	 *
	 * @return void
	 */
	public function testACountCanBeRaisedAlone(): void {
		$counts = ErasureBucket::emptyCounts();
		$counts[ErasureBucket::PROTECTED][ErasureBucket::FILES] += 3;

		$this->assertSame(expected: 3, actual: $counts['protected']['files']);
		$this->assertSame(expected: 0, actual: $counts['erasable']['files']);
		$this->assertSame(expected: 0, actual: $counts['protected']['objects']);
		$this->assertSame(expected: ErasureBucket::emptyCounts()['protected']['files'], actual: 0);
	}//end testACountCanBeRaisedAlone()

	/**
	 * The vocabulary keeps its three distinct grounds and four count kinds.
	 *
	 * @return void
	 */
	public function testTheVocabularyHasNoDuplicates(): void {
		$this->assertCount(expectedCount: 3, haystack: array_unique(ErasureBucket::BUCKETS));
		$this->assertCount(expectedCount: 4, haystack: array_unique(ErasureBucket::KINDS));
		$this->assertCount(
			expectedCount: 3,
			haystack: array_unique([ErasureBucket::GROUND_UNRESOLVABLE, ErasureBucket::GROUND_IMMUTABLE, ErasureBucket::GROUND_SHARED_RECORD])
		);
	}//end testTheVocabularyHasNoDuplicates()
}//end class
