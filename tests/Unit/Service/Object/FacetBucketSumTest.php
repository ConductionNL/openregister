<?php

/**
 * Facets of a content search count the chunk-only hits too (#4039).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use OCA\OpenRegister\Service\Object\FacetBucketSum;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-facets-of-a-content-search-count-both-arms
 */
class FacetBucketSumTest extends TestCase {

	/**
	 * A chunk-only hit adds to its schema's bucket, or opens one, under `@self`.
	 *
	 * @return void
	 */
	public function testAChunkOnlyHitIsCountedInTheSchemaFacet(): void {
		$metadata = [
			'@self' => [
				'schema' => [
					'type' => 'terms',
					'buckets' => [['key' => 12, 'results' => 1, 'label' => 'Publicatie']],
				],
			],
			'status' => ['type' => 'terms', 'buckets' => [], 'missing' => ['results' => 1]],
		];
		$chunkArm = [
			'@self' => [
				'schema' => [
					'type' => 'terms',
					'buckets' => [['key' => 12, 'results' => 1, 'label' => 'Publicatie'], ['key' => 14, 'results' => 2, 'label' => 'Bijlage']],
				],
			],
			'status' => ['type' => 'terms', 'buckets' => [['key' => 'open', 'results' => 1, 'label' => 'open']], 'missing' => ['results' => 2]],
			'thema' => ['type' => 'terms', 'buckets' => [['key' => 'klimaat', 'results' => 3, 'label' => 'klimaat']]],
		];

		$sum = (new FacetBucketSum())->sum(facets: $metadata, more: $chunkArm);

		$this->assertSame(
			[['key' => 12, 'results' => 2, 'label' => 'Publicatie'], ['key' => 14, 'results' => 2, 'label' => 'Bijlage']],
			$sum['@self']['schema']['buckets']
		);
		$this->assertSame([['key' => 'open', 'results' => 1, 'label' => 'open']], $sum['status']['buckets']);
		$this->assertSame(3, $sum['status']['missing']['results']);
		$this->assertSame($chunkArm['thema'], $sum['thema']);
	}//end testAChunkOnlyHitIsCountedInTheSchemaFacet()

	/**
	 * Keys that compare loosely equal stay separate buckets.
	 *
	 * @return void
	 */
	public function testKeysAreComparedExactly(): void {
		$sum = (new FacetBucketSum())->sum(
			facets: ['f' => ['buckets' => [['key' => '1', 'results' => 1]]]],
			more: ['f' => ['buckets' => [['key' => 1, 'results' => 1], ['key' => true, 'results' => 1]]]]
		);

		$this->assertCount(3, $sum['f']['buckets']);
	}//end testKeysAreComparedExactly()

	/**
	 * Both `results` and `count` add when numeric; a non-numeric counter and a scalar
	 * leaf that both sides carry are left as the first side has them.
	 *
	 * @return void
	 */
	public function testNumericCountersAddAndOtherValuesStay(): void {
		$sum = (new FacetBucketSum())->sum(
			facets: [
				'f'    => ['buckets' => [['key' => 'a', 'results' => 2, 'count' => '3']]],
				'type' => 'terms',
			],
			more: [
				'f'    => ['buckets' => [['key' => 'a', 'results' => 'many', 'count' => 4]]],
				'type' => 'other',
			]
		);

		$this->assertSame([['key' => 'a', 'results' => 2, 'count' => 7]], $sum['f']['buckets']);
		$this->assertSame('terms', $sum['type']);
	}//end testNumericCountersAddAndOtherValuesStay()

	/**
	 * The chunk-arm facet query drops the term and scope, and names the table and the owners.
	 *
	 * @return void
	 */
	public function testTheChunkArmFacetQueryNamesTheOwnersNotTheTerm(): void {
		$query = (new ContentSearchHandler(
			chunkMapper: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface::class),
			fileMapper: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface::class),
			objectMapper: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class),
			logger: $this->createMock(\Psr\Log\LoggerInterface::class)
		))->chunkArmFacetQuery(
			countQuery: [
				'_search' => 'Klimaatakkoord',
				'_content_search' => true,
				'_facets' => ['@self' => ['schema' => ['type' => 'terms']]],
				'_schemas' => [12, 14],
				'@self' => ['schema' => [12, 14], 'organisation' => 'org-a'],
				'status' => 'open',
				'_rbac' => true,
			],
			group: ['register' => 3, 'schema' => 14, 'uuids' => ['u-1', 'u-2']]
		);

		$this->assertSame(
			[
				'_facets' => ['@self' => ['schema' => ['type' => 'terms']]],
				'@self' => ['organisation' => 'org-a'],
				'status' => 'open',
				'_rbac' => true,
				'_register' => 3,
				'_schema' => 14,
				'_ids' => ['u-1', 'u-2'],
			],
			$query
		);
	}//end testTheChunkArmFacetQueryNamesTheOwnersNotTheTerm()
}//end class
