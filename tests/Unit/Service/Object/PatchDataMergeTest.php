<?php

/**
 * PatchDataMerge and SavedObjectScope: the PATCH merge and the saved-object log context.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\PatchDataMerge;
use OCA\OpenRegister\Service\Object\SavedObjectScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Null clears, maps merge recursively, lists replace wholesale; the log context names the object.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PatchDataMerge::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SavedObjectScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PatchDataMergeTest extends TestCase {

	/**
	 * Scalars replace, new keys are added, untouched keys stay and an explicit null clears.
	 *
	 * @return void
	 */
	public function testScalarsReplaceAndNullClears(): void {
		$merged = (new PatchDataMerge())->merge(
			stored: ['title' => 'Old', 'status' => 'open', 'note' => 'keep me'],
			patch: ['title' => 'New', 'status' => null, 'extra' => 1]
		);

		$this->assertSame(['title' => 'New', 'status' => null, 'note' => 'keep me', 'extra' => 1], $merged);
	}//end testScalarsReplaceAndNullClears()

	/**
	 * Two maps merge recursively, keeping the nested keys the patch does not name.
	 *
	 * @return void
	 */
	public function testMapsMergeRecursively(): void {
		$merged = (new PatchDataMerge())->merge(
			stored: ['address' => ['street' => 'Main', 'geo' => ['lat' => 1, 'lon' => 2]]],
			patch: ['address' => ['geo' => ['lat' => 9]]]
		);

		$this->assertSame(['address' => ['street' => 'Main', 'geo' => ['lat' => 9, 'lon' => 2]]], $merged);
	}//end testMapsMergeRecursively()

	/**
	 * A list on either side replaces the stored value wholesale.
	 *
	 * @return void
	 */
	public function testListsReplaceWholesale(): void {
		$merge = new PatchDataMerge();

		$this->assertSame(['tags' => ['c']], $merge->merge(stored: ['tags' => ['a', 'b']], patch: ['tags' => ['c']]));
		$this->assertSame(['meta' => ['x']], $merge->merge(stored: ['meta' => ['k' => 'v']], patch: ['meta' => ['x']]));
		$this->assertSame(['meta' => ['k' => 'v']], $merge->merge(stored: ['meta' => ['x']], patch: ['meta' => ['k' => 'v']]));
		$this->assertSame(['meta' => ['k' => 'v']], $merge->merge(stored: ['meta' => 'flat'], patch: ['meta' => ['k' => 'v']]));
	}//end testListsReplaceWholesale()

	/**
	 * The log context of a failure carries its message and the object's identity triple.
	 *
	 * @return void
	 */
	public function testTheSavedScopeLogContextNamesTheObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-42');
		$scope = new SavedObjectScope(object: $object, registerId: 3, schemaId: null);

		$this->assertSame(
			['exception' => 'disk full', 'uuid' => 'u-42', 'register' => 3, 'schema' => null],
			$scope->logContext(failure: new RuntimeException('disk full'))
		);
	}//end testTheSavedScopeLogContextNamesTheObject()
}//end class
