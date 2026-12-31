<?php

/**
 * OpenRegister SchemaPageTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaListing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaListing;

use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The page and tenancy flag of one schema listing.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaListing\SchemaPage::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class SchemaPageTest extends TestCase {
	/**
	 * A query without an offset reads from the first row.
	 *
	 * @return void
	 */
	public function testAQueryWithoutAnOffsetStartsAtTheFirstRow(): void {
		$page = new SchemaPage(query: new ListQuery(limit: 10), multitenancy: true);

		self::assertSame(expected: 0, actual: $page->offset());
	}

	/**
	 * The offset and both parts are kept as given.
	 *
	 * @return void
	 */
	public function testTheOffsetAndBothPartsAreKeptAsGiven(): void {
		$query = new ListQuery(limit: 5, offset: 20);
		$page  = new SchemaPage(query: $query, multitenancy: false);

		self::assertSame(expected: 20, actual: $page->offset());
		self::assertSame(expected: $query, actual: $page->query);
		self::assertFalse(condition: $page->multitenancy);
	}
}
