<?php

/**
 * StoreSearchFallback Test
 *
 * The empty search answer for an outcome without cards.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-upstream-failures-must-map-to-generic-outcomes-distinguishing-unreachable-from-invalid
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Controller\Support\StoreSearchFallback;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for StoreSearchFallback.
 */
class StoreSearchFallbackTest extends TestCase {
	/**
	 * Without a store block the answer carries only the outcome and empty lists.
	 *
	 * @return void
	 */
	public function testWithoutStoreAllListsAreEmpty(): void {
		$response = (new StoreSearchFallback())->answer(outcome: 'not_configured', store: null);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(
			expected: ['outcome' => 'not_configured', 'cards' => [], 'kinds' => [], 'builtIn' => []],
			actual: $response->getData()
		);
	}//end testWithoutStoreAllListsAreEmpty()

	/**
	 * With a store block the declared kinds still ride back, with no cards.
	 *
	 * @return void
	 */
	public function testWithStoreTheDeclaredKindsRideBack(): void {
		$store    = StoreManifest::fromManifest(appId: 'myapp', manifest: ['store' => ['kinds' => ['register', 'schema']]]);
		$response = (new StoreSearchFallback())->answer(outcome: 'unreachable', store: $store);
		$data     = $response->getData();

		$this->assertSame(expected: 'unreachable', actual: $data['outcome']);
		$this->assertSame(expected: [], actual: $data['cards']);
		$this->assertSame(expected: ['register', 'schema'], actual: $data['kinds']);
		$this->assertSame(expected: $store->builtIn, actual: $data['builtIn']);
	}//end testWithStoreTheDeclaredKindsRideBack()
}//end class
