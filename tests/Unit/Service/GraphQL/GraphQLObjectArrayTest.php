<?php

/**
 * Tests for the GraphQL output array of an object.
 *
 * The object's data (as `getObject()` gives it, with its `id`) comes back with its uuid, register, schema and owner
 * added as `_` fields, and its created and updated times as ATOM strings, or
 * null when the object has none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\GraphQL\GraphQLObjectArray;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\GraphQL\GraphQLObjectArray::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class GraphQLObjectArrayTest extends TestCase {

	public function testTheDataComesBackWithItsMetadataFields(): void {
		$object = new ObjectEntity();
		$object->setObject(['title' => 'Kaas', 'count' => 3]);
		$object->setUuid('u-1');
		$object->setRegister('7');
		$object->setSchema('12');
		$object->setOwner('alice');
		$object->setCreated(new DateTime('2026-12-01 10:00:00', new DateTimeZone('UTC')));
		$object->setUpdated(new DateTime('2026-12-02 11:30:00', new DateTimeZone('+01:00')));

		$this->assertSame(
			[
				'id' => 'u-1',
				'title' => 'Kaas',
				'count' => 3,
				'_uuid' => 'u-1',
				'_register' => '7',
				'_schema' => '12',
				'_created' => '2026-12-01T10:00:00+00:00',
				'_updated' => '2026-12-02T11:30:00+01:00',
				'_owner' => 'alice',
			],
			(new GraphQLObjectArray())->of(object: $object)
		);
	}

	public function testMissingTimesAndOwnerReadNull(): void {
		$object = new ObjectEntity();
		$object->setObject([]);
		$object->setUuid('u-2');

		$row = (new GraphQLObjectArray())->of(object: $object);

		$this->assertSame('u-2', $row['_uuid']);
		$this->assertArrayHasKey('_created', $row);
		$this->assertNull($row['_created']);
		$this->assertNull($row['_updated']);
		$this->assertNull($row['_owner']);
	}

	public function testAMetadataFieldOverridesADataKeyOfTheSameName(): void {
		$object = new ObjectEntity();
		$object->setObject(['_uuid' => 'spoofed']);
		$object->setUuid('real');

		$this->assertSame('real', (new GraphQLObjectArray())->of(object: $object)['_uuid']);
	}
}//end class
