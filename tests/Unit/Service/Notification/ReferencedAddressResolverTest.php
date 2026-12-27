<?php

/**
 * Unit tests for ReferencedAddressResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifier;
use OCA\OpenRegister\Service\Notification\ReferencedAddressResolver;
use OCA\OpenRegister\Service\Notification\ReferenceLookupServices;
use OCA\OpenRegister\Service\Notification\ReferenceOrigin;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The resolver follows each reference of a path, checks tenant and schema at
 * every hop, and answers with the address or the reason there is none.
 */
class ReferencedAddressResolverTest extends TestCase {

	private const REF = '#/components/schemas/supplier';

	/**
	 * A resolver over the given objects, all of schema 7 except where set.
	 *
	 * @param array<string, ObjectEntity> $objects Objects by uuid.
	 *
	 * @return ReferencedAddressResolver
	 */
	private function resolver(array $objects): ReferencedAddressResolver {
		$operations = $this->createMock(ObjectOperationsInterface::class);
		$operations->method('find')->willReturnCallback(
			static function (...$arguments) use ($objects): ?ObjectEntity {
				$id = (string)($arguments['id'] ?? $arguments[0]);
				if (isset($objects[$id]) === false) {
					throw new \RuntimeException('not found: ' . $id);
				}

				return $objects[$id];
			}
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($this->referencing(['next']));

		$refs = $this->createMock(SchemaReferenceResolverInterface::class);
		$refs->method('resolveSchemaReference')->willReturnCallback(
			static fn (string $reference): ?string => ($reference === self::REF ? '7' : null)
		);

		return new ReferencedAddressResolver(
			lookups: new ReferenceLookupServices(objects: $operations, schemas: $schemas, refs: $refs),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end resolver()

	/**
	 * A schema whose given properties reference the supplier schema.
	 *
	 * @param array<int, string> $properties The reference properties.
	 *
	 * @return Schema
	 */
	private function referencing(array $properties): Schema {
		$schema = new Schema();
		$declared = [];
		foreach ($properties as $property) {
			$declared[$property] = ['type' => 'string', '$ref' => self::REF];
		}

		$schema->setProperties($declared);
		return $schema;
	}//end referencing()

	/**
	 * An object of schema 7 in an organisation.
	 *
	 * @param string               $uuid         Its uuid.
	 * @param array<string, mixed> $data         Its data.
	 * @param string               $organisation Its organisation.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data, string $organisation='org-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('7');
		$object->setObject($data);
		$object->setOrganisation($organisation);
		return $object;
	}//end object()

	/**
	 * Two hops through declared references reach the address.
	 *
	 * @return void
	 */
	public function testTwoHopsReachTheAddress(): void {
		$deep = $this->object(uuid: 'deep', data: ['contactEmail' => ' deep@example.org ']);
		$first = $this->object(uuid: 'first', data: ['next' => ['uuid' => 'deep']]);
		$origin = $this->object(uuid: 'origin', data: ['supplier' => 'first']);

		$resolved = $this->resolver(objects: ['first' => $first, 'deep' => $deep])->resolve(
			origin: new ReferenceOrigin(object: $origin, data: $origin->getObject(), schema: $this->referencing(['supplier'])),
			path: 'supplier.next.contactEmail'
		);

		$this->assertSame(['address' => 'deep@example.org', 'reason' => null], $resolved);
	}//end testTwoHopsReachTheAddress()

	/**
	 * Each failing hop answers with its own reason and no address.
	 *
	 * @return void
	 */
	public function testEachFailureNamesItsReason(): void {
		$foreign = $this->object(uuid: 'foreign', data: ['contactEmail' => 'f@example.org'], organisation: 'org-2');
		$origin = $this->object(
			uuid: 'origin',
			data: ['supplier' => 'foreign', 'missing' => 'nobody', 'plain' => 'not an address', 'empty' => '']
		);
		$schema = $this->referencing(['supplier', 'missing']);
		$resolver = $this->resolver(objects: ['foreign' => $foreign]);
		$at = new ReferenceOrigin(object: $origin, data: $origin->getObject(), schema: $schema);

		$this->assertSame(ReferencedAddressResolver::REASON_OTHER_TENANT, $resolver->resolve(origin: $at, path: 'supplier.contactEmail')['reason']);
		$this->assertSame(ReferencedAddressResolver::REASON_REFERENCE_NOT_FOUND, $resolver->resolve(origin: $at, path: 'missing.contactEmail')['reason']);
		$this->assertSame(ReferencedAddressResolver::REASON_NOT_AN_ADDRESS, $resolver->resolve(origin: $at, path: 'plain')['reason']);
		$this->assertSame(ReferencedAddressResolver::REASON_NO_REFERENCE, $resolver->resolve(origin: $at, path: 'empty.contactEmail')['reason']);
		$this->assertSame(ReferencedAddressResolver::REASON_NO_REFERENCE, $resolver->resolve(origin: $at, path: 'a.b.c.d.e')['reason']);
		$this->assertNull($resolver->resolve(origin: $at, path: 'supplier.contactEmail')['address']);
	}//end testEachFailureNamesItsReason()

	/**
	 * The notifier's reasons are the resolver's, so callers that compare
	 * against either keep working.
	 *
	 * @return void
	 */
	public function testTheNotifierReasonsAreTheResolverReasons(): void {
		$this->assertSame(ReferencedAddressResolver::REASON_NO_REFERENCE, ReferencedAddressNotifier::REASON_NO_REFERENCE);
		$this->assertSame(ReferencedAddressResolver::REASON_REFERENCE_NOT_FOUND, ReferencedAddressNotifier::REASON_REFERENCE_NOT_FOUND);
		$this->assertSame(ReferencedAddressResolver::REASON_OTHER_TENANT, ReferencedAddressNotifier::REASON_OTHER_TENANT);
		$this->assertSame(ReferencedAddressResolver::REASON_NOT_AN_ADDRESS, ReferencedAddressNotifier::REASON_NOT_AN_ADDRESS);
	}//end testTheNotifierReasonsAreTheResolverReasons()
}//end class
