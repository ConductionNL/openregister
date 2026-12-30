<?php

/**
 * Direct tests for SourcedObjectBinding::toEntity().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SourcedObjectBindingTest extends TestCase {

	/**
	 * A sourced row becomes an unsaved entity in the bound register and schema, ids as strings.
	 *
	 * @return void
	 */
	public function testToEntityBindsRegisterSchemaUuidAndData(): void {
		$register = new Register();
		$register->setId(6);
		$schema = new Schema();
		$schema->setId(9173);
		$binding = new SourcedObjectBinding($register, $schema);

		$entity = $binding->toEntity('0b9a1c2e-4d5f-4a6b-8c7d-9e0f1a2b3c4d', ['naam' => 'Zuidwaard']);

		$this->assertSame('0b9a1c2e-4d5f-4a6b-8c7d-9e0f1a2b3c4d', $entity->getUuid());
		$this->assertSame('6', $entity->getRegister());
		$this->assertSame('9173', $entity->getSchema());
		$this->assertSame('Zuidwaard', $entity->getObject()['naam']);
		$this->assertNull($entity->getId());
	}

	/**
	 * Two calls give two independent entities.
	 *
	 * @return void
	 */
	public function testEachCallIsAFreshEntity(): void {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$binding = new SourcedObjectBinding($register, $schema);

		$first  = $binding->toEntity('a', ['n' => 1]);
		$second = $binding->toEntity('b', ['n' => 2]);

		$this->assertNotSame($first, $second);
		$this->assertSame(1, $first->getObject()['n']);
		$this->assertSame(2, $second->getObject()['n']);
		$this->assertSame('b', $second->getUuid());
	}
}
