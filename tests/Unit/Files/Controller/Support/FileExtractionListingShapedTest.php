<?php

/**
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\FileExtractionListing;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * How a listing shapes its rows: risk level filter, then PHP sort and page.
 */
class FileExtractionListingShapedTest extends TestCase {
	/**
	 * A listing for the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return FileExtractionListing
	 */
	private function listing(array $params): FileExtractionListing {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => $params[$key] ?? $default
		);
		return new FileExtractionListing(request: $request);
	}//end listing()

	/**
	 * A response body with rows of the given risk levels and entity counts.
	 *
	 * @return array{success: true, data: list<array<string, mixed>>, count: int}
	 */
	private static function body(): array {
		return [
			'success' => true,
			'data' => [
				['id' => 1, 'riskLevel' => 'high', 'entityCount' => 3],
				['id' => 2, 'riskLevel' => 'low', 'entityCount' => 9],
				['id' => 3, 'riskLevel' => 'high', 'entityCount' => 7],
				['id' => 4, 'riskLevel' => 'none', 'entityCount' => 1],
			],
			'count' => 40,
		];
	}//end body()

	/**
	 * Without a risk level and with a database sort, the body is left as it is.
	 *
	 * @return void
	 */
	public function testDatabaseSortedListingIsLeftAlone(): void {
		$this->assertSame(expected: self::body(), actual: $this->listing(params: [])->shaped(result: self::body()));
	}//end testDatabaseSortedListingIsLeftAlone()

	/**
	 * A risk level keeps only its rows and recounts them.
	 *
	 * @return void
	 */
	public function testRiskLevelKeepsOnlyItsRowsAndRecounts(): void {
		$shaped = $this->listing(params: ['riskLevel' => 'high'])->shaped(result: self::body());

		$this->assertSame(expected: [1, 3], actual: array_column($shaped['data'], 'id'));
		$this->assertSame(expected: 2, actual: $shaped['count']);
	}//end testRiskLevelKeepsOnlyItsRowsAndRecounts()

	/**
	 * An empty risk level filters nothing.
	 *
	 * @return void
	 */
	public function testEmptyRiskLevelFiltersNothing(): void {
		$shaped = $this->listing(params: ['riskLevel' => ''])->shaped(result: self::body());

		$this->assertCount(expectedCount: 4, haystack: $shaped['data']);
		$this->assertSame(expected: 40, actual: $shaped['count']);
	}//end testEmptyRiskLevelFiltersNothing()

	/**
	 * A PHP sort sorts all rows, counts them and then cuts the page.
	 *
	 * @return void
	 */
	public function testPhpSortSortsCountsThenCuts(): void {
		$shaped = $this->listing(params: ['sort' => 'entityCount', 'order' => 'DESC', 'limit' => 2, 'offset' => 1])
			->shaped(result: self::body());

		$this->assertSame(expected: [3, 1], actual: array_column($shaped['data'], 'id'));
		$this->assertSame(expected: 4, actual: $shaped['count']);
	}//end testPhpSortSortsCountsThenCuts()

	/**
	 * A restricted listing cuts the page in PHP even with a database sort.
	 *
	 * @return void
	 */
	public function testRestrictedListingCutsInPhp(): void {
		$listing = $this->listing(params: ['limit' => 1, 'offset' => 2]);
		$listing->restrict(restricted: true);
		$shaped = $listing->shaped(result: self::body());

		$this->assertSame(expected: [3], actual: array_column($shaped['data'], 'id'));
		$this->assertSame(expected: 4, actual: $shaped['count']);
	}//end testRestrictedListingCutsInPhp()
}//end class
