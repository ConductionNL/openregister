<?php

/**
 * ContentSearchReachTest
 *
 * Which chunk owners a content search may answer, and the widening's default reach.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ContentSearchReach;
use OCA\OpenRegister\Service\Object\ContentSearchWidening;
use OCA\OpenRegister\Service\Object\MetadataArmPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ContentSearchReach::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ContentSearchWidening::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MetadataArmPage::class)]
final class ContentSearchReachTest extends TestCase {

	/**
	 * Without an id restriction every object may be answered.
	 *
	 * @return void
	 */
	public function testWithoutARestrictionEveryObjectIsAllowed(): void {
		$reach = new ContentSearchReach();

		$this->assertNull(actual: $reach->activeOrgUuid);
		$this->assertNull(actual: $reach->ids);
		$this->assertTrue(condition: $reach->allowsId(object: $this->object(uuid: 'any', id: 9)));
	}//end testWithoutARestrictionEveryObjectIsAllowed()

	/**
	 * A restriction answers an object named by its uuid or its id, and no other.
	 *
	 * @return void
	 */
	public function testARestrictionAllowsANamedUuidOrIdOnly(): void {
		$reach = new ContentSearchReach(activeOrgUuid: 'org-1', ids: ['uuid-a', '42']);

		$this->assertSame(expected: 'org-1', actual: $reach->activeOrgUuid);
		$this->assertTrue(condition: $reach->allowsId(object: $this->object(uuid: 'uuid-a', id: 1)));
		$this->assertTrue(condition: $reach->allowsId(object: $this->object(uuid: 'other', id: 42)));
		$this->assertFalse(condition: $reach->allowsId(object: $this->object(uuid: 'other', id: 7)));
	}//end testARestrictionAllowsANamedUuidOrIdOnly()

	/**
	 * An empty restriction answers no object at all.
	 *
	 * @return void
	 */
	public function testAnEmptyRestrictionAllowsNothing(): void {
		$this->assertFalse(condition: (new ContentSearchReach(ids: []))->allowsId(object: $this->object(uuid: 'uuid-a', id: 1)));
	}//end testAnEmptyRestrictionAllowsNothing()

	/**
	 * A widening built without a reach answers every object.
	 *
	 * @return void
	 */
	public function testAWideningWithoutAReachHasAnUnrestrictedOne(): void {
		$widening = new ContentSearchWidening(query: [], page: new MetadataArmPage(results: [], total: 0, limit: 10));

		$this->assertNull(actual: $widening->reach->activeOrgUuid);
		$this->assertNull(actual: $widening->reach->ids);
		$this->assertTrue(condition: $widening->allowsId(object: $this->object(uuid: 'any', id: 3)));
	}//end testAWideningWithoutAReachHasAnUnrestrictedOne()

	/**
	 * A widening answers exactly what its reach allows.
	 *
	 * @return void
	 */
	public function testAWideningAsksItsReachWhichIdsAreAllowed(): void {
		$widening = new ContentSearchWidening(
			query: [],
			page: new MetadataArmPage(results: [], total: 0, limit: 10),
			reach: new ContentSearchReach(activeOrgUuid: 'org-2', ids: ['uuid-b'])
		);

		$this->assertSame(expected: 'org-2', actual: $widening->reach->activeOrgUuid);
		$this->assertTrue(condition: $widening->allowsId(object: $this->object(uuid: 'uuid-b', id: 5)));
		$this->assertFalse(condition: $widening->allowsId(object: $this->object(uuid: 'uuid-c', id: 6)));
	}//end testAWideningAsksItsReachWhichIdsAreAllowed()

	/**
	 * An object with the given uuid and id.
	 *
	 * @param string $uuid The uuid.
	 * @param int    $id   The id.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid, int $id): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setId($id);

		return $object;
	}//end object()
}//end class
