<?php

/**
 * The `@self` form of an object: its persisted fields in a fixed order, the
 * collection fields as `[]` when unset, and the transient fields by their
 * `@self` name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\ObjectEntity
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ObjectEntity;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Db\EmptyJsonHydration;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson;
use OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides;
use OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectEntityJson::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(EmptyJsonHydration::class)]
#[UsesClass(ObjectSelfOverrides::class)]
#[UsesClass(ObjectTransientFields::class)]
class ObjectEntityJsonTest extends TestCase {

	public function testAnEmptyObjectSerialisesEveryKeyInOrder(): void {
		$json = (new ObjectEntityJson())->metadata([]);

		$this->assertSame(
			[
				'id', 'slug', 'name', 'description', 'summary', 'image', 'uri', 'version', 'register',
				'schema', 'schemaVersion',
				'files', 'relations', 'locked', 'owner', 'organisation', 'groups', 'authorization',
				'folder', 'application', 'validation', 'quality', 'geo', 'retention', 'tmlo',
				'size', 'updated', 'lastUserActivity', 'created', 'deleted', 'archived', 'frozen',
				'status', 'source', 'mail', 'contacts', 'notes', 'todos', 'calendar', 'talk', 'deck',
			],
			array_keys($json)
		);
	}//end testAnEmptyObjectSerialisesEveryKeyInOrder()

	public function testUnsetCollectionsAreEmptyArraysAndTheRestNull(): void {
		$json = (new ObjectEntityJson())->metadata([]);

		foreach (ObjectEntityJson::EMPTY_AS_ARRAY as $name) {
			$this->assertSame([], $json[$name], $name);
		}

		$this->assertNull($json['locked']);
		$this->assertNull($json['mail']);
		$this->assertNull($json['updated']);
	}//end testUnsetCollectionsAreEmptyArraysAndTheRestNull()

	public function testTheNameFallsBackToTheUuidAndTheDescriptionDoesNot(): void {
		$json = (new ObjectEntityJson())->metadata(['uuid' => 'u-1', 'name' => null, 'description' => null]);

		$this->assertSame('u-1', $json['id']);
		$this->assertSame('u-1', $json['name']);
		$this->assertNull($json['description']);
	}//end testTheNameFallsBackToTheUuidAndTheDescriptionDoesNot()

	public function testTheIdentityFieldsAreCopiedUnderTheirOwnNames(): void {
		$fields = [
			'uuid' => 'u-2', 'slug' => 'kadernota', 'name' => 'Kadernota', 'description' => 'De kadernota',
			'summary' => 'Kort', 'image' => 'k.png', 'uri' => 'https://example.org/k', 'version' => '1.2.0',
			'register' => '5', 'schema' => '7', 'schemaVersion' => '0.3.0',
		];
		$json = (new ObjectEntityJson())->metadata($fields);

		$this->assertSame('u-2', $json['id']);
		foreach (['slug', 'name', 'description', 'summary', 'image', 'uri', 'version', 'register', 'schema', 'schemaVersion'] as $name) {
			$this->assertSame($fields[$name], $json[$name], $name);
		}
	}//end testTheIdentityFieldsAreCopiedUnderTheirOwnNames()

	public function testDatesAreIso8601(): void {
		$json = (new ObjectEntityJson())->metadata(['created' => new DateTime('2026-12-27T10:00:00+00:00')]);

		$this->assertSame('2026-12-27T10:00:00+00:00', $json['created']);
		$this->assertNull(ObjectEntityJson::isoDate(null));
	}//end testDatesAreIso8601()

	public function testTransientFieldsAreKeyedByTheirSelfName(): void {
		$transient = (new ObjectEntityJson())->transient(
			['archivalRetention' => ['years' => 7], 'identityKey' => 'K-1', 'watching' => true]
		);

		$this->assertSame(['years' => 7], $transient['_retention']);
		$this->assertSame('K-1', $transient['key']);
		$this->assertTrue($transient['watching']);
		$this->assertTrue($transient['favourite']);
		$this->assertNull($transient['urn']);
		$this->assertCount(23, $transient);
	}//end testTransientFieldsAreKeyedByTheirSelfName()

	public function testTheEntityServesExactlyTheHelpersForm(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-2');
		$entity->setName('Een object');
		$entity->setStatus('open');

		$self = $entity->getObjectArray();

		$this->assertSame('u-2', $self['id']);
		$this->assertSame('Een object', $self['name']);
		$this->assertSame('open', $self['status']);
		$this->assertSame([], $self['files']);
		$this->assertArrayNotHasKey('urn', $self);
		$this->assertSame([], $entity->getFiles());
	}//end testTheEntityServesExactlyTheHelpersForm()
	public function testHydrateFillsTheEntityThroughItsSetters(): void {
		$entity = new ObjectEntity();

		(new ObjectEntityJson())->hydrate(entity: $entity, object: ['uuid' => 'u-3', 'name' => 'Gevuld', 'files' => [], 'noSuchField' => 'x']);

		$this->assertSame('u-3', $entity->getUuid());
		$this->assertSame('Gevuld', $entity->getName());
		$this->assertSame([], $entity->getFiles(), 'an empty JSON field is stored as null and read back as []');
	}//end testHydrateFillsTheEntityThroughItsSetters()

	public function testTheEntityHydratesThroughTheHelper(): void {
		$entity = (new ObjectEntity())->hydrate(['uuid' => 'u-4', 'status' => 'open']);

		$this->assertSame('u-4', $entity->getUuid());
		$this->assertSame('open', $entity->getStatus());
	}//end testTheEntityHydratesThroughTheHelper()
}//end class
