<?php

/**
 * Picking the text rules among the match rules, and scoring them for one pair.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ObjectTextSimilarity::textRules()} and {@see ObjectTextSimilarity::scoredRules()}.
 */
class ObjectTextSimilarityRulesTest extends TestCase {

	/**
	 * The similarity under test.
	 *
	 * @var ObjectTextSimilarity
	 */
	private ObjectTextSimilarity $similarity;

	/**
	 * Build the similarity with ports these methods never call.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->similarity = new ObjectTextSimilarity(
			files: $this->createMock(FileScopeInterface::class),
			signatures: $this->createMock(TextSignatureRowsInterface::class)
		);
	}//end setUp()

	/**
	 * Only rules whose method is text are kept, reindexed, in their order.
	 *
	 * @return void
	 */
	public function testTextRulesKeepsOnlyTextRules(): void {
		$rules = [
			['field' => 'name', 'method' => 'exact'],
			['method' => 'text', 'weight' => 2],
			['field' => 'kvk', 'method' => 'fuzzy'],
			['method' => 'text'],
		];

		$this->assertSame([['method' => 'text', 'weight' => 2], ['method' => 'text']], $this->similarity->textRules(rules: $rules));
		$this->assertSame([], $this->similarity->textRules(rules: [['field' => 'name', 'method' => 'exact']]));
	}//end testTextRulesKeepsOnlyTextRules()

	/**
	 * Each text rule is scored with its weight (1 when undeclared); a weight of 0 or less is left out.
	 *
	 * @return void
	 */
	public function testScoredRulesCarryWeightAndSimilarity(): void {
		$rules = [
			['method' => 'text', 'weight' => '2.5'],
			['field' => 'name', 'method' => 'exact', 'weight' => 3],
			['method' => 'text'],
			['method' => 'text', 'weight' => 0],
			['method' => 'text', 'weight' => -1],
			['method' => 'text', 'weight' => 'heavy'],
		];

		$this->assertSame(
			[
				['field' => 'text', 'method' => 'text', 'weight' => 2.5, 'similarity' => 0.8],
				['field' => 'text', 'method' => 'text', 'weight' => 1.0, 'similarity' => 0.8],
				['field' => 'text', 'method' => 'text', 'weight' => 1.0, 'similarity' => 0.8],
			],
			$this->similarity->scoredRules(rules: $rules, similarity: 0.8)
		);
	}//end testScoredRulesCarryWeightAndSimilarity()
}//end class
