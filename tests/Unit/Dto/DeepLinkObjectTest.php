<?php

/**
 * Unit tests for DeepLinkObject.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/deep-link-registry/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Dto;

use OCA\OpenRegister\Dto\DeepLinkObject;
use PHPUnit\Framework\TestCase;

/**
 * The object carries its register, schema and data, and withData() keeps the pair.
 */
final class DeepLinkObjectTest extends TestCase {

	/**
	 * An object made with for() has the ids and no data.
	 *
	 * @return void
	 */
	public function testForCarriesTheIdsAndNoData(): void {
		$object = DeepLinkObject::for(registerId: 7, schemaId: 12);

		$this->assertSame(7, $object->registerId());
		$this->assertSame(12, $object->schemaId());
		$this->assertSame([], $object->objectData);
	}//end testForCarriesTheIdsAndNoData()

	/**
	 * withData() returns a new object with the data and the same ids, and leaves the original alone.
	 *
	 * @return void
	 */
	public function testWithDataKeepsTheIdsAndLeavesTheOriginal(): void {
		$bare   = DeepLinkObject::for(registerId: 3, schemaId: 4);
		$filled = $bare->withData(objectData: ['uuid' => 'abc', 'id' => 'abc']);

		$this->assertNotSame($bare, $filled);
		$this->assertSame(3, $filled->registerId());
		$this->assertSame(4, $filled->schemaId());
		$this->assertSame(['uuid' => 'abc', 'id' => 'abc'], $filled->objectData);
		$this->assertSame([], $bare->objectData);
	}//end testWithDataKeepsTheIdsAndLeavesTheOriginal()
}//end class
