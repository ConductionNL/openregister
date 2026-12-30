<?php

/**
 * Scenario test: a schema's attribution stamps the audit entry of a write (avg-verwerkingsregister OR-PA-2).
 *
 * A schema whose configuration names a resolvable processing activity makes
 * the audit-trail entry of an update reference that activity's uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
final class AuditTrailSchemaAttributionScenarioTest extends TestCase {

	/**
	 * An object in a schema that names a resolvable activity is audited under that activity's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-apps-must-contribute-processing-activities-and-attribution-declaratively-via-x-openregister-processing-or-pa-2
	 */
	public function testAnUpdateInAnAnnotatedSchemaIsAuditedUnderTheSchemasActivity(): void {
		$activity = new Verwerkingsactiviteit();
		$activity->setUuid('act-dienstverlening');

		$vrw = $this->createMock(VerwerkingsactiviteitMapper::class);
		$vrw->method('resolveReference')->willReturnCallback(
			static fn (string $reference): ?Verwerkingsactiviteit => ($reference === 'dienstverlening' ? $activity : null)
		);

		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-processing-activity' => 'dienstverlening']);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration([]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				VerwerkingsactiviteitMapper::class => $vrw,
				SchemaMapperInterface::class       => $schemas,
				RegisterMapperInterface::class     => $registers,
				default                            => throw new \RuntimeException('not registered: '.$id),
			}
		);

		$mapper = new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, new NullLogger(), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);

		$object = new ObjectEntity();
		$object->setUuid('klantcontact-1');
		$object->setSchema('7');
		$object->setRegister('2');

		// The entry built for the update carries the activity the schema names.
		$entry = new AuditTrail();
		$stamp = new ReflectionMethod(AuditTrailMapper::class, 'stampAttributions');
		$stamp->invoke($mapper, $entry, $object);
		$this->assertSame('act-dienstverlening', $entry->getProcessingActivityId());
	}//end testAnUpdateInAnAnnotatedSchemaIsAuditedUnderTheSchemasActivity()
}//end class
