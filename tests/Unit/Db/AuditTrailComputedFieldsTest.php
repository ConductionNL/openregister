<?php

/**
 * AuditTrailMapper computed fields Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#scenario-computed-value-change-recorded-in-audit-trail
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The audit entry of a save names the computed fields the engine rewrote.
 */
final class AuditTrailComputedFieldsTest extends TestCase {

	/**
	 * The mapper, whose container serves a schema with one computed field.
	 *
	 * @param bool $schemaFound Whether the schema can be loaded.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(bool $schemaFound=true): AuditTrailMapper {
		$schema = new Schema();
		$schema->setProperties(
			[
				'achternaam' => ['type' => 'string'],
				'volledig'   => ['type' => 'string', 'computed' => ['expression' => '{{ achternaam }}', 'evaluateOn' => 'save']],
			]
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($schemaFound === true) {
			$schemas->method('find')->willReturn($schema);
		} else {
			$schemas->method('find')->willThrowException(new \RuntimeException('no such schema'));
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($schemas);

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices(
				$container,
				$this->createMock(LoggerInterface::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IRequest::class)
			)
		);
	}//end mapper()

	/**
	 * A change of the surname that also rewrites the computed full name.
	 *
	 * @return AuditedChange
	 */
	private function change(): AuditedChange {
		$before = $this->object(surname: 'de Vries', fullName: 'Jan de Vries');
		$after  = $this->object(surname: 'van Dijk', fullName: 'Jan van Dijk');

		return new AuditedChange(old: $before, new: $after);
	}//end change()

	/**
	 * A stored object.
	 *
	 * @param string $surname  The surname.
	 * @param string $fullName The computed full name.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $surname, string $fullName): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['achternaam' => $surname, 'volledig' => $fullName]);

		return $object;
	}//end object()

	/**
	 * The recomputed field is named; the field the user changed is not.
	 *
	 * @return void
	 */
	public function testARecomputedFieldIsNamedOnTheEntry(): void {
		$change = $this->change();
		$trail  = $this->mapper()->buildEntry(change: $change);

		$this->assertSame(expected: ['volledig'], actual: $trail->getChanged()['computedFields']);
	}//end testARecomputedFieldIsNamedOnTheEntry()

	/**
	 * A schema that cannot be loaded leaves the entry without the mark, and the entry is still built.
	 *
	 * @return void
	 */
	public function testAnUnavailableSchemaLeavesTheEntryUnmarked(): void {
		$change = $this->change();
		$trail  = $this->mapper(schemaFound: false)->buildEntry(change: $change);

		$this->assertArrayNotHasKey('computedFields', (array)$trail->getChanged());
	}//end testAnUnavailableSchemaLeavesTheEntryUnmarked()
}//end class
