<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite;
use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrs;
use OCA\OpenRegister\Search\Service\GraphQL\SelectionContext;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use OCA\OpenRegister\Search\Service\Quality\PairDismissal;
use PHPUnit\Framework\TestCase;

/**
 * Public methods of small lib/Search carriers no test called:
 * PairDismissal::verdict, ObjectTextSimilarity::similarity, MetricEntrySite::error/declares,
 * SelectionContext::deeper and GeoResponseCrs::refusal.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class SearchSmallCarriersDirectTest extends TestCase {

	public function testADismissalVerdictCarriesFingerprintReasonAndWho(): void {
		$this->assertSame(
			['fingerprint' => 'fp-1', 'reason' => 'different people', 'dismissedBy' => 'anneli'],
			(new PairDismissal('fp-1', 'different people', 'anneli'))->verdict()
		);
	}//end testADismissalVerdictCarriesFingerprintReasonAndWho()

	private function similarity(): ObjectTextSimilarity {
		return new ObjectTextSimilarity($this->createMock(FileScopeInterface::class), $this->createMock(TextSignatureMapper::class));
	}//end similarity()

	public function testSimilarityIsTheBestPairAcrossBothObjectsFiles(): void {
		$first = [[1, 2, 3, 4], [9, 9, 9, 9]];
		$second = [[1, 2, 0, 0], [9, 9, 9, 0]];
		$this->assertSame(0.75, $this->similarity()->similarity($first, $second));
		$this->assertSame(0.75, $this->similarity()->similarity($second, $first));
		$this->assertSame(1.0, $this->similarity()->similarity([[5, 6]], [[5, 6], [0, 0]]), 'a later, weaker pair does not lower the best');
	}//end testSimilarityIsTheBestPairAcrossBothObjectsFiles()

	public function testSimilarityOfObjectsWithoutSignaturesIsZero(): void {
		$this->assertSame(0.0, $this->similarity()->similarity([], [[1, 2]]));
		$this->assertSame(0.0, $this->similarity()->similarity([[1, 2]], []));
		$this->assertSame(0.0, $this->similarity()->similarity([[1, 2]], [[3, 4]]));
	}//end testSimilarityOfObjectsWithoutSignaturesIsZero()

	public function testAMetricErrorNamesTheAggregationAndTheEntry(): void {
		$site = new MetricEntrySite('open-cases', 2, ['op', 'field']);
		$this->assertSame(
			[['code' => 'metric-op-unknown', 'message' => 'Aggregation "open-cases" metrics[2]: unknown op "median"']],
			$site->error('metric-op-unknown', ': unknown op "median"')
		);
	}//end testAMetricErrorNamesTheAggregationAndTheEntry()

	public function testAMetricEntryDeclaresOnlyItsOwnKeysStrictly(): void {
		$site = new MetricEntrySite('n', 0, ['op', 'field', '0']);
		$this->assertTrue($site->declares('field'));
		$this->assertFalse($site->declares('alias'));
		$this->assertFalse((new MetricEntrySite('n', 0, [0]))->declares('0'), 'the key list is compared strictly');
	}//end testAMetricEntryDeclaresOnlyItsOwnKeysStrictly()

	public function testAGraphQLSelectionGoesOneLevelDeeperKeepingTheVariables(): void {
		$context = new SelectionContext(2, ['id' => 'x']);
		$deeper = $context->deeper();
		$this->assertNotSame($context, $deeper);
		$this->assertSame(3, $deeper->depth);
		$this->assertSame(['id' => 'x'], $deeper->variables);
		$this->assertSame(2, $context->depth, 'the outer context is unchanged');
		$this->assertNull((new SelectionContext(0, null))->deeper()->variables);
	}//end testAGraphQLSelectionGoesOneLevelDeeperKeepingTheVariables()

	public function testAnUnsupportedCrsRefusalListsWhatIsSupported(): void {
		$crs = new GeoResponseCrs('EPSG:3857');
		$this->assertFalse($crs->isServable());
		$this->assertSame(
			['error' => 'Unsupported CRS. Supported values: EPSG:4326, EPSG:28992', 'supported' => ['EPSG:4326', 'EPSG:28992']],
			$crs->refusal()
		);
	}//end testAnUnsupportedCrsRefusalListsWhatIsSupported()
}//end class
