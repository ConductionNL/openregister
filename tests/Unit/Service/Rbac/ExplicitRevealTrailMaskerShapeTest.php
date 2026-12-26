<?php

/**
 * Entry-shape tests for ExplicitRevealTrailMasker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use JsonSerializable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Raw rows, serialisable entries and entries the masker cannot read.
 *
 * @covers \OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealChangeMask
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses \OCA\OpenRegister\Kernel\Contracts\AuditCategory
 * @uses \OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets
 */
class ExplicitRevealTrailMaskerShapeTest extends TestCase {

	/**
	 * An unreadable schema is looked up once, and every change of its entries is masked;
	 * a raw row's JSON text is masked and re-encoded.
	 *
	 * @return void
	 */
	public function testUnreadableSchemaMasksEverythingAndIsLookedUpOnce(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('find')->willThrowException(new RuntimeException('deleted'));
		$masker = new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class));

		$result = $masker->mask(
			entries: [
				['schema' => 9, 'changed' => json_encode(['iban' => ['old' => 'NL91ABNA0417164300', 'new' => null]])],
				['schema' => '9', 'changed' => ['name' => 'Jan Jansen']],
			]
		);

		$this->assertSame(json_encode(['iban' => ['old' => '*****4300', 'new' => null]]), $result[0]['changed']);
		$this->assertSame(['name' => '*****nsen'], $result[1]['changed']);
	}//end testUnreadableSchemaMasksEverythingAndIsLookedUpOnce()

	/**
	 * The schemas the entries name are preloaded once, each id once, and not again once read.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 *
	 * @return void
	 */
	public function testTheEntriesSchemasArePreloadedOnceBeforeTheyAreRead(): void {
		$trail = new \OCA\OpenRegister\Db\AuditTrail();
		$trail->setSchema(4);
		$trail->setChanged(['name' => 'Jan Jansen']);
		$mapper  = $this->createMock(SchemaMapperInterface::class);
		$preload = [];
		$mapper->method('preloadUnfiltered')->willReturnCallback(static function (array $ids) use (&$preload): void {
			$preload[] = $ids;
		});
		$mapper->method('find')->willThrowException(new RuntimeException('deleted'));
		$masker = new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class));

		$masker->mask(entries: [['schema' => 9, 'changed' => []], ['schema' => '9', 'changed' => []], $trail, ['schema' => 'slug'], ['changed' => []]]);
		$masker->mask(entries: [['schema' => 9, 'changed' => []], ['schema' => 7, 'changed' => []]]);

		$this->assertSame([[9, 4], [7]], $preload);
	}//end testTheEntriesSchemasArePreloadedOnceBeforeTheyAreRead()

	/**
	 * A serialisable entry is read through jsonSerialize(); with no schema named everything is masked.
	 *
	 * @return void
	 */
	public function testSerialisableEntryWithoutSchemaIsMasked(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->never())->method('find');
		$entry = new class implements JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['schema' => '', 'changed' => ['bsn' => '123456782']];
			}
		};

		$result = (new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)))->mask(entries: ['e' => $entry]);

		$this->assertSame(['schema' => '', 'changed' => ['bsn' => '*****6782']], $result['e']);
	}//end testSerialisableEntryWithoutSchemaIsMasked()

	/**
	 * Entries it cannot read, and entries on a schema with no explicit-reveal property, pass unchanged.
	 *
	 * @return void
	 */
	public function testUnreadableEntriesAndUnaffectedSchemasPassUnchanged(): void {
		$plain = new Schema();
		$plain->setProperties(['name' => ['type' => 'string']]);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturn($plain);

		$entries = [
			'scalar',
			['schema' => 3, 'changed' => '{not json'],
			['schema' => 3, 'changed' => null],
			['schema' => 3, 'changed' => ['name' => 'Jan Jansen']],
		];

		$this->assertSame($entries, (new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)))->mask(entries: $entries));
	}//end testUnreadableEntriesAndUnaffectedSchemasPassUnchanged()

	/**
	 * A settings change names an app and a setting, not a schema, and masked its
	 * secrets when it was written; it passes unmasked, while a schema-less object
	 * row is still masked.
	 *
	 * @return void
	 */
	public function testASettingsChangeIsNotMaskedAsAnObjectRow(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->never())->method('find');
		$settings = [
			'schema' => null,
			'action' => 'settings.updated',
			'changed' => ['app' => 'openregister', 'key' => 'multitenancy.enabled', 'old' => 'true', 'new' => 'false', 'secret' => ''],
		];
		$objectRow = ['schema' => null, 'action' => 'update', 'changed' => ['bsn' => '123456782']];

		$result = (new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)))->mask(entries: [$settings, $objectRow]);

		$this->assertSame($settings, $result[0]);
		$this->assertSame(['bsn' => '*****6782'], $result[1]['changed']);
	}//end testASettingsChangeIsNotMaskedAsAnObjectRow()

	/**
	 * A deleted schema's own entry, an authorisation rule change and a revoked
	 * token name a definition or a token, not a record's values: they pass
	 * unmasked even though their schema can no longer be read, while an object
	 * row of that deleted schema is still masked.
	 *
	 * @return void
	 */
	public function testAdministrativeAndTokenRowsAreNotMaskedAsObjectRows(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willThrowException(new RuntimeException('deleted'));
		$deleted = [
			'schema' => 139,
			'action' => 'schema.deleted',
			'changed' => ['slug' => 'oude-meldingen', 'title' => 'Oude meldingen', 'version' => '0.0.1', 'propertyCount' => 0, 'sha256' => 'abc'],
		];
		$rule = [
			'schema' => 139,
			'action' => 'schema.authorization.updated',
			'changed' => ['schema' => 'meldingen', 'authorization' => ['old' => ['read' => ['behandelaars']], 'new' => ['read' => ['behandelaars', 'stagiairs']]]],
		];
		$register = ['schema' => null, 'action' => 'register.deleted', 'changed' => ['slug' => 'archief', 'title' => 'Archief']];
		$token = [
			'schema' => null,
			'action' => 'api-token.revoked',
			'changed' => ['token' => ['id' => 't1', 'name' => 'koppeling-gis', 'expires' => null], 'owner' => 'jan'],
		];
		$objectRow = ['schema' => 139, 'action' => 'update', 'changed' => ['bsn' => '123456782']];

		$result = (new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)))->mask(entries: [$deleted, $rule, $register, $token, $objectRow]);

		$this->assertSame($deleted, $result[0]);
		$this->assertSame($rule, $result[1]);
		$this->assertSame($register, $result[2]);
		$this->assertSame($token, $result[3]);
		$this->assertSame(['bsn' => '*****6782'], $result[4]['changed']);
	}//end testAdministrativeAndTokenRowsAreNotMaskedAsObjectRows()
}//end class
