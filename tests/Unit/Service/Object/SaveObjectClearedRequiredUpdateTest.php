<?php

/**
 * An update through SaveObject::prepareObjectForUpdate() cannot clear a required property that has a default.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

/**
 * SaveObject write-path key-order preservation tests (openregister#1720).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;

/**
 * The update path refuses a cleared required property with a default and keeps every other update working.
 */
class SaveObjectClearedRequiredUpdateTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	private SaveObject $handler;
	private SchemaMapper $schemaMapper;

	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$this->handler = new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->schemaMapper, tables: $this->createMock(MagicMapper::class)),
						unifiedObjectMapper: $this->createMock(MagicMapper::class)
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->createMock(AuditTrailMapper::class),
						settingsService: $this->createMock(SettingsService::class),
						tmloService: $this->createMock(\OCA\OpenRegister\Service\TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class)
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->createMock(MetadataHydrationHandler::class),
						filePropertyHandler: $this->createMock(FilePropertyHandler::class),
						linkedEntityHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
						sourceLanguages: $this->createMock(\OCA\OpenRegister\Service\TranslationProjectionService::class),
						translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class)
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->createMock(IUserSession::class),
					urlGenerator: $this->createMock(IURLGenerator::class),
					logger: $this->createMock(LoggerInterface::class)
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class)
				)
			),
			propertyRbacHandler: new PropertyRbacHandler(caller: new \OCA\OpenRegister\Service\PropertyRbacCaller($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)), rules: new \OCA\OpenRegister\Service\PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class))), logger: $this->createMock(LoggerInterface::class)),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)
		);
	}

	/**
	 * A schema with a free-form object-typed "mapping" property (no `$ref` —
	 * an ordinary ordered map, e.g. the openconnector mapping/cast-rule shape)
	 * plus a plain sibling property.
	 */
	private function statusSchema(): Schema {
		$schema = new Schema();
		$idProp = (new ReflectionClass($schema))->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($schema, 220);
		$schema->setSlug('status-default');
		$schema->setProperties(
			[
				'name' => ['type' => 'string'],
				'status' => ['type' => 'string', 'default' => 'open'],
			]
		);
		$schema->setRequired(['status']);
		$this->schemaMapper->method('find')->willReturn($schema);

		return $schema;
	}

	private function prepareUpdate(Schema $schema, array $data): array {
		$existing = new ObjectEntity();
		$existing->setUuid('11111111-2222-3333-4444-555555555555');
		$existing->setSchema(220);
		$existing->setRegister(65);
		$existing->setObject(['name' => 'Permit', 'status' => 'closed']);

		$method = new ReflectionMethod(SaveObject::class, 'prepareObjectForUpdate');
		$method->setAccessible(true);

		return $method->invokeArgs(
			$this->handler,
			[new UpdatePreparation(existingObject: $existing, schema: $schema, payload: new ObjectPayload(data: $data, selfData: []))]
		)->getObject();
	}

	public function testAnUpdateClearingARequiredPropertyWithADefaultIsRefused(): void {
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('status');

		$this->prepareUpdate(schema: $this->statusSchema(), data: ['name' => 'Permit', 'status' => '']);
	}

	public function testAnUpdateSendingNullIsRefused(): void {
		$this->expectException(ValidationException::class);

		$this->prepareUpdate(schema: $this->statusSchema(), data: ['name' => 'Permit', 'status' => null]);
	}

	public function testAnUpdateWithAValueIsPrepared(): void {
		$prepared = $this->prepareUpdate(schema: $this->statusSchema(), data: ['name' => 'Permit', 'status' => 'pending']);

		$this->assertSame('pending', $prepared['status']);
	}
}
