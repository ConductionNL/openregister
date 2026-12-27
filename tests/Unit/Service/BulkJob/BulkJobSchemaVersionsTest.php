<?php

/**
 * Unit tests for BulkJobSchemaVersions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\BulkJob\BulkJobSchemaVersions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The homogeneity guard reads, counts and names the schema versions of a selection.
 */
#[CoversClass(BulkJobSchemaVersions::class)]
final class BulkJobSchemaVersionsTest extends TestCase {

	/**
	 * An object at a schema version.
	 *
	 * @param string|null $version The version, or null for none.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function objectAt(?string $version): ObjectEntity {
		$object = new ObjectEntity();
		if ($version !== null) {
			$object->setSchemaVersion($version);
		}

		return $object;
	}//end objectAt()

	/**
	 * An object without a schema version, or with an empty one, has none; a versioned one gives its version.
	 *
	 * @return void
	 */
	public function testAnUnversionedObjectHasNoVersion(): void {
		$versions = new BulkJobSchemaVersions();

		self::assertNull($versions->of(object: self::objectAt(version: null)));
		self::assertNull($versions->of(object: self::objectAt(version: '')));
		self::assertSame('1.2.0', $versions->of(object: self::objectAt(version: '1.2.0')));
	}//end testAnUnversionedObjectHasNoVersion()

	/**
	 * Objects are counted per version, sorted, with the unversioned ones under their own name.
	 *
	 * @return void
	 */
	public function testObjectsAreCountedPerVersionInOrder(): void {
		$counts = (new BulkJobSchemaVersions())->counts(
			objects: [self::objectAt(version: '2.0.0'), self::objectAt(version: '1.0.0'), self::objectAt(version: null), self::objectAt(version: '1.0.0')]
		);

		self::assertSame(['1.0.0' => 2, '2.0.0' => 1, 'unversioned' => 1], $counts);
	}//end testObjectsAreCountedPerVersionInOrder()

	/**
	 * The readable list names each version with its count.
	 *
	 * @return void
	 */
	public function testTheListNamesEachVersionWithItsCount(): void {
		self::assertSame('1.0.0 (3), 2.0.0 (1)', (new BulkJobSchemaVersions())->describe(versions: ['1.0.0' => 3, '2.0.0' => 1]));
		self::assertSame('', (new BulkJobSchemaVersions())->describe(versions: []));
	}//end testTheListNamesEachVersionWithItsCount()
}//end class
