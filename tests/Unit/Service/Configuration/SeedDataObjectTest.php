<?php

/**
 * Unit tests for SeedDataObject.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\SeedDataObject;
use OCA\OpenRegister\Service\Configuration\SeedImport;
use PHPUnit\Framework\TestCase;

/**
 * A seed object splits off its related items, starts in its pass's register
 * and schema, and carries the stored object its lookup finds.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class SeedDataObjectTest extends TestCase
{

	/**
	 * The pass a seed object is read in.
	 *
	 * @return SeedImport
	 */
	private function seedPass(): SeedImport {
		$result = ['objects' => []];
		$seed   = new SeedImport(configData: [], result: $result);
		$seed->schema = new Schema();
		$seed->targetRegister = new Register();
		$seed->targetRegisterId = 7;
		return $seed;
	}//end seedPass()

	/**
	 * The related items leave the data and the pass's register and schema are its own.
	 *
	 * @return void
	 */
	public function testSplitsRelatedItemsAndTakesThePassTarget(): void {
		$seed   = $this->seedPass();
		$object = new SeedDataObject(data: ['slug' => 'a', '_relatedItems' => ['x']], seed: $seed);

		self::assertSame(expected: ['slug' => 'a'], actual: $object->data);
		self::assertSame(expected: ['x'], actual: $object->relatedItems);
		self::assertSame(expected: $seed->schema, actual: $object->schema);
		self::assertSame(expected: $seed->targetRegister, actual: $object->register);
		self::assertSame(expected: 7, actual: $object->registerId);
	}//end testSplitsRelatedItemsAndTakesThePassTarget()

	/**
	 * A new seed object has no stored match until its lookup finds one.
	 *
	 * @return void
	 */
	public function testCarriesTheStoredObjectItMatches(): void {
		$object = new SeedDataObject(data: [], seed: $this->seedPass());
		self::assertNull(actual: $object->stored);
		self::assertFalse(condition: $object->ambiguous);

		$stored         = new ObjectEntity();
		$object->stored = $stored;
		self::assertSame(expected: $stored, actual: $object->stored);
	}//end testCarriesTheStoredObjectItMatches()
}//end class
