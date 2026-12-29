<?php

/**
 * Tests for DashboardListing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\DashboardListing;
use PHPUnit\Framework\TestCase;

/**
 * Which schemas a dashboard register entry lists, and how each schema entry looks.
 */
final class DashboardListingTest extends TestCase {
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-'.$id);
		$schema->setTitle('Schema '.$id);

		return $schema;
	}

	public function testWithoutASchemaIdEverySchemaIsListed(): void {
		$listing = new DashboardListing();

		self::assertTrue($listing->includes(schema: self::schema(id: 11)));
		self::assertTrue($listing->includes(schema: self::schema(id: 12)));
	}

	public function testWithASchemaIdOnlyThatSchemaIsListed(): void {
		$listing = new DashboardListing(schemaId: 12);

		self::assertFalse($listing->includes(schema: self::schema(id: 11)));
		self::assertTrue($listing->includes(schema: self::schema(id: 12)));
	}

	public function testAStatsOnlyEntryIsTheIdAndTheStatistics(): void {
		$stats = ['objects' => ['total' => 4]];

		$entry = (new DashboardListing(statsOnly: true))->entry(schema: self::schema(id: 11), stats: $stats);

		self::assertSame(['id' => 11, 'stats' => $stats], $entry);
	}

	public function testAFullEntryIsTheSerializedSchemaWithItsStatistics(): void {
		$stats  = ['objects' => ['total' => 4]];
		$schema = self::schema(id: 11);

		$entry = (new DashboardListing())->entry(schema: $schema, stats: $stats);

		self::assertSame($stats, $entry['stats']);
		self::assertSame('schema-11', $entry['slug']);
		self::assertSame('Schema 11', $entry['title']);
		self::assertSame(array_merge($schema->jsonSerialize(), ['stats' => $stats]), $entry);
	}
}
