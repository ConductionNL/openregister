<?php

/**
 * An object that is no party, or whose schema cannot be read, carries no addresses or indicators.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Party\PartyService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Party\PartyService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class PartyServiceUndeclaredPartyTest extends TestCase {

	/**
	 * An object with the given schema id and an e-mail property.
	 *
	 * @param string|null $schemaId The schema id, null for none.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(?string $schemaId): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('party-1');
		$object->setSchema($schemaId);
		$object->setObject(['email' => 'jan@example.org']);

		return $object;
	}//end object()

	/**
	 * An object without a schema is no party: no declaration is looked up.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNoParty(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method('schemas');
		$service = new PartyService($this->createMock(ObjectOperationsInterface::class), $catalog);
		$object  = $this->object(schemaId: null);

		$this->assertNull($service->definitionFor(party: $object));
		$this->assertSame([], $service->addresses(party: $object));
		$this->assertSame([], $service->indicators(party: $object));
	}//end testAnObjectWithoutASchemaIsNoParty()

	/**
	 * A schema that cannot be read reads as no declaration, and is asked for once.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaReadsAsNoDeclarationAndIsAskedOnce(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('Schema 9 not found'));
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$service = new PartyService($this->createMock(ObjectOperationsInterface::class), $catalog);
		$object  = $this->object(schemaId: '9');

		$this->assertNull($service->definitionFor(party: $object));
		$this->assertSame([], $service->addresses(party: $object));
		$this->assertSame([], $service->indicators(party: $object));
	}//end testAnUnreadableSchemaReadsAsNoDeclarationAndIsAskedOnce()
}//end class
