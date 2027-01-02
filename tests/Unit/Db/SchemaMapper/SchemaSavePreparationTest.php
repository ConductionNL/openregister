<?php

/**
 * A schema is given its identifiers and required list before its save checks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSavePreparation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaSavePreparation::class)]
class SchemaSavePreparationTest extends TestCase {

	/**
	 * A new schema gets a uuid, a slug from its title and the required list its properties declare.
	 *
	 * @return void
	 */
	public function testANewSchemaIsPrepared(): void {
		$schema = new Schema();
		$schema->setTitle('Case file');
		$schema->setProperties([
			'title' => ['type' => 'string', 'required' => true],
			'note' => ['type' => 'string'],
		]);

		SchemaSavePreparation::prepare(schema: $schema);

		$this->assertNotEmpty($schema->getUuid());
		$this->assertNotEmpty($schema->getSlug());
		$this->assertSame(['title'], $schema->getRequired());
	}//end testANewSchemaIsPrepared()

	/**
	 * A schema about to be inserted gets its facet configuration, and no updated stamp.
	 *
	 * @return void
	 */
	public function testACreatedSchemaGetsItsFacets(): void {
		$schema = new Schema();
		$schema->setProperties(['status' => ['type' => 'string', 'facetable' => true]]);

		SchemaSavePreparation::finishCreate(schema: $schema);

		$this->assertArrayHasKey('object_fields', $schema->getFacets());
		$this->assertArrayHasKey('@self', $schema->getFacets());
		$this->assertNull($schema->getUpdated());
	}//end testACreatedSchemaGetsItsFacets()

	/**
	 * A schema about to be updated gets its facet configuration and is stamped as updated now.
	 *
	 * @return void
	 */
	public function testAnUpdatedSchemaGetsItsFacetsAndIsStampedNow(): void {
		$schema = new Schema();
		$before = new \DateTime();

		SchemaSavePreparation::finishUpdate(schema: $schema);

		$this->assertArrayHasKey('@self', $schema->getFacets());
		$this->assertInstanceOf(\DateTime::class, $schema->getUpdated());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $schema->getUpdated()->getTimestamp());
	}//end testAnUpdatedSchemaGetsItsFacetsAndIsStampedNow()

	/**
	 * A schema with a notification block, as the configuration stores it.
	 *
	 * @param array<string, mixed>|null $notifications The block, or null for none.
	 *
	 * @return Schema
	 */
	private static function notifying(?array $notifications): Schema {
		$schema = new Schema();
		$configuration = [];
		if ($notifications !== null) {
			$configuration['x-openregister-notifications'] = $notifications;
		}
		$schema->setConfiguration($configuration);
		return $schema;
	}//end notifying()

	/**
	 * A save that leaves the notification block as stored keeps it; a changed or added block does not.
	 *
	 * @return void
	 */
	public function testKeepsNotificationsComparesTheStoredBlock(): void {
		$block = ['rules' => [['event' => 'created', 'recipients' => ['group:admin']]]];

		$this->assertTrue(SchemaSavePreparation::keepsNotifications(old: self::notifying($block), new: self::notifying($block)));
		$this->assertTrue(SchemaSavePreparation::keepsNotifications(old: self::notifying(null), new: self::notifying(null)));
		$this->assertFalse(SchemaSavePreparation::keepsNotifications(old: self::notifying(null), new: self::notifying($block)));
		$this->assertFalse(SchemaSavePreparation::keepsNotifications(old: self::notifying($block), new: self::notifying(null)));
	}//end testKeepsNotificationsComparesTheStoredBlock()

	/**
	 * An entity that is not a schema never keeps a schema's notification block.
	 *
	 * @return void
	 */
	public function testANonSchemaEntityDoesNotKeepNotifications(): void {
		$other = $this->getMockBuilder(\OCP\AppFramework\Db\Entity::class)->getMock();

		$this->assertFalse(SchemaSavePreparation::keepsNotifications(old: self::notifying(null), new: $other));
	}//end testANonSchemaEntityDoesNotKeepNotifications()
}//end class
