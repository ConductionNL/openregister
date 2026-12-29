<?php

/**
 * RegisterRememberedListTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Db\RegisterRememberedList;
use OCA\OpenRegister\Db\RequestIdentityMap;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests the remembered register list moved out of RegisterMapper.
 */
class RegisterRememberedListTest extends TestCase {

	/**
	 * A full-list listing gets the remembered registers of its own tenancy scope only.
	 *
	 * @return void
	 */
	public function testFullListingGetsTheRememberedRegistersOfItsScope(): void {
		$first = new Register();
		$first->setId(1);
		$second = new Register();
		$second->setId(2);

		$cache = new RequestIdentityMap();
		$cache->rememberAll(multitenancy: true, entities: [$first, $second]);

		$list = new RegisterRememberedList(findCache: $cache);

		$remembered = $list->forListing(listing: $this->everyRow(multitenancy: true));
		$this->assertContainsOnlyInstancesOf(Register::class, $remembered);
		$this->assertSame([1, 2], array_map(static fn (Register $register): int => $register->getId(), $remembered));
		$this->assertNull($list->forListing(listing: $this->everyRow(multitenancy: false)));
	}//end testFullListingGetsTheRememberedRegistersOfItsScope()

	/**
	 * A paged listing is never answered from memory.
	 *
	 * @return void
	 */
	public function testPagedListingIsNull(): void {
		$cache = new RequestIdentityMap();
		$cache->rememberAll(multitenancy: true, entities: [new Register()]);

		$paged = new RegisterListing(query: new ListQuery(limit: 10, offset: 0), multitenancy: true);

		$this->assertNull((new RegisterRememberedList(findCache: $cache))->forListing(listing: $paged));
	}//end testPagedListingIsNull()

	/**
	 * Nothing remembered means the list must be read.
	 *
	 * @return void
	 */
	public function testNothingRememberedIsNull(): void {
		$list = new RegisterRememberedList(findCache: new RequestIdentityMap());

		$this->assertNull($list->forListing(listing: $this->everyRow(multitenancy: true)));
	}//end testNothingRememberedIsNull()

	/**
	 * A listing for every row, in the given tenancy scope.
	 *
	 * @param bool $multitenancy Whether the organisation filter applies.
	 *
	 * @return RegisterListing
	 */
	private function everyRow(bool $multitenancy): RegisterListing {
		return new RegisterListing(multitenancy: $multitenancy);
	}//end everyRow()
}//end class
