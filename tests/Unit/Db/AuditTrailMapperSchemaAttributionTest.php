<?php

/**
 * A write's audit row carries the processing activity its schema or register annotates.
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
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The audit row of an update names the activity of the schema, else of the register.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailMapperSchemaAttributionTest extends TestCase {

	private const ANNOTATION = 'x-openregister-processing-activity';

	/**
	 * Start from an empty ambient cause stack.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
	}//end setUp()

	/**
	 * And leave nothing behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new WriteCause())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An update in a schema that annotates a resolvable activity is stamped with that activity.
	 *
	 * @return void
	 */
	public function testASchemaAnnotationStampsTheUpdateRow(): void {
		$trail = $this->updateTrail(schemaConfig: [self::ANNOTATION => 'klantcontact'], registerConfig: [], known: ['klantcontact' => 'activity-uuid-schema']);

		$this->assertSame('activity-uuid-schema', $trail->getProcessingActivityId());
	}//end testASchemaAnnotationStampsTheUpdateRow()

	/**
	 * The schema's activity wins over the register's.
	 *
	 * @return void
	 */
	public function testTheSchemaActivityWinsOverTheRegisterActivity(): void {
		$trail = $this->updateTrail(
			schemaConfig: [self::ANNOTATION => 'schema-ref'],
			registerConfig: [self::ANNOTATION => 'register-ref'],
			known: ['schema-ref' => 'activity-uuid-schema', 'register-ref' => 'activity-uuid-register']
		);

		$this->assertSame('activity-uuid-schema', $trail->getProcessingActivityId());
	}//end testTheSchemaActivityWinsOverTheRegisterActivity()

	/**
	 * A schema reference that resolves to nothing falls through to the register's activity.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaReferenceFallsThroughToTheRegister(): void {
		$trail = $this->updateTrail(
			schemaConfig: [self::ANNOTATION => 'typo'],
			registerConfig: [self::ANNOTATION => 'register-ref'],
			known: ['register-ref' => 'activity-uuid-register']
		);

		$this->assertSame('activity-uuid-register', $trail->getProcessingActivityId());
	}//end testAnUnknownSchemaReferenceFallsThroughToTheRegister()

	/**
	 * A schema and register without the annotation leave the row untagged.
	 *
	 * @return void
	 */
	public function testNoAnnotationLeavesTheRowUntagged(): void {
		$trail = $this->updateTrail(schemaConfig: ['other' => 'x'], registerConfig: [], known: ['klantcontact' => 'activity-uuid-schema']);

		$this->assertNull($trail->getProcessingActivityId());
	}//end testNoAnnotationLeavesTheRowUntagged()

	/**
	 * Build the audit row of an update to an object whose schema and register carry the given configuration.
	 *
	 * @param array<string, mixed>  $schemaConfig   The schema's configuration.
	 * @param array<string, mixed>  $registerConfig The register's configuration.
	 * @param array<string, string> $known          Reference to activity uuid, for the references that resolve.
	 *
	 * @return AuditTrail
	 */
	private function updateTrail(array $schemaConfig, array $registerConfig, array $known): AuditTrail {
		$vrw = $this->createMock(VerwerkingsactiviteitMapper::class);
		$vrw->method('resolveReference')->willReturnCallback(
			static function (string $reference) use ($known): ?Verwerkingsactiviteit {
				if (array_key_exists($reference, $known) === false) {
					return null;
				}

				$activity = new Verwerkingsactiviteit();
				$activity->setUuid($known[$reference]);
				return $activity;
			}
		);

		$schema = new Schema();
		$schema->setConfiguration($schemaConfig);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration($registerConfig);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$services = [
			VerwerkingsactiviteitMapper::class => $vrw,
			SchemaMapperInterface::class       => $schemas,
			RegisterMapperInterface::class     => $registers,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				return ($services[$id] ?? throw new \RuntimeException('not registered: ' . $id));
			}
		);

		$mapper = new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);

		return $mapper->buildEntry(change: new AuditedChange(old: $this->object(status: 'open'), new: $this->object(status: 'closed')));
	}//end updateTrail()

	/**
	 * A stored object without a per-action override.
	 *
	 * @param string $status Its status.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => $status]);

		return $object;
	}//end object()
}//end class
