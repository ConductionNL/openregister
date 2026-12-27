<?php

/**
 * The administrator's audit-trail lists strip writeOnly values, as the object read does.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker;
use OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * writeOnly applies to every reader of the audit trail, administrators included.
 *
 * @covers \OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker
 * @covers \OCA\OpenRegister\Service\Rbac\WriteOnlyChangeSets
 * @uses \OCA\OpenRegister\Service\PropertyRbacHandler
 * @uses \OCA\OpenRegister\Service\PropertyRbacCaller
 * @uses \OCA\OpenRegister\Service\PropertyRbacRules
 * @uses \OCA\OpenRegister\Service\PropertyRevealRecorder
 * @uses \OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm
 * @uses \OCA\OpenRegister\Kernel\Contracts\AuditCategory
 * @uses \OCA\OpenRegister\Search\Service\Search\PlaceholderResolver
 * @uses \OCA\OpenRegister\Service\Calculation\CalculationEvaluator
 * @uses \OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver
 * @uses \OCA\OpenRegister\Service\Rules\ConditionDialect
 * @uses \OCA\OpenRegister\Service\Rules\NamedConditionEvaluator
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
class AuditTrailWriteOnlyForEveryReaderTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * A top-level writeOnly property's old and new values are dropped; other changes stay.
	 *
	 * @return void
	 */
	public function testTopLevelWriteOnlyChangeIsDropped(): void {
		$entry = new AuditTrail();
		$entry->setSchema(7);
		$entry->setAction('update');
		$entry->setChanged(
			[
				'name' => ['old' => 'Platform A', 'new' => 'Platform B'],
				'secret' => ['old' => 'old-secret-value', 'new' => 'new-secret-value'],
			]
		);

		$rows = $this->masker()->mask(entries: [$entry]);

		$this->assertSame(['name' => ['old' => 'Platform A', 'new' => 'Platform B']], $rows[0]['changed']);
		$this->assertStringNotContainsString('secret-value', (string)json_encode($rows));
	}//end testTopLevelWriteOnlyChangeIsDropped()

	/**
	 * A declared nested writeOnly path is removed from both sides and from the relations mirror.
	 *
	 * @return void
	 */
	public function testNestedWriteOnlyPathIsStrippedFromBothSidesAndTheMirror(): void {
		$row = [
			'schema' => 7,
			'action' => 'update',
			'changed' => json_encode(
				[
					'config' => [
						'old' => ['url' => 'https://a.example', 'auth' => ['key' => 'old-nested-value']],
						'new' => ['url' => 'https://b.example', 'auth' => ['key' => 'new-nested-value']],
					],
					'@self' => [
						'old' => ['relations' => ['config.auth.key' => 'old-nested-value', 'owner' => 'u1']],
						'new' => ['relations' => ['config.auth.key' => 'new-nested-value', 'owner' => 'u1']],
					],
				]
			),
		];

		$rows    = $this->masker()->mask(entries: [$row]);
		$changed = json_decode($rows[0]['changed'], true);

		$this->assertSame('https://a.example', $changed['config']['old']['url']);
		$this->assertSame('https://b.example', $changed['config']['new']['url']);
		$this->assertArrayNotHasKey('key', $changed['config']['old']['auth'] ?? []);
		$this->assertArrayNotHasKey('key', $changed['config']['new']['auth'] ?? []);
		$this->assertSame(['owner' => 'u1'], $changed['@self']['new']['relations']);
		$this->assertStringNotContainsString('nested-value', $rows[0]['changed']);
	}//end testNestedWriteOnlyPathIsStrippedFromBothSidesAndTheMirror()

	/**
	 * An entry of a schema without writeOnly or explicit-reveal properties is left as it is.
	 *
	 * @return void
	 */
	public function testSchemaWithoutWriteOnlyLeavesTheEntryAlone(): void {
		$plain = new Schema();
		$plain->setProperties(['name' => ['type' => 'string']]);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturn($plain);

		$entries = [['schema' => 3, 'action' => 'update', 'changed' => ['name' => ['old' => 'a', 'new' => 'b']]]];

		$this->assertSame($entries, $this->masker(mapper: $mapper)->mask(entries: $entries));
	}//end testSchemaWithoutWriteOnlyLeavesTheEntryAlone()

	/**
	 * A stored entry keeps a marker that a writeOnly value changed, never the value.
	 *
	 * @return void
	 */
	public function testStoredEntryKeepsAMarkerNotTheValue(): void {
		$changed = [
			'name' => ['old' => 'Platform A', 'new' => 'Platform B'],
			'secret' => ['old' => null, 'new' => 'new-secret-value'],
			'config' => [
				'old' => ['url' => 'https://a.example', 'auth' => ['key' => 'old-nested-value']],
				'new' => ['url' => 'https://a.example', 'auth' => ['key' => 'new-nested-value']],
			],
		];

		$stored = (new WriteOnlyChangeSets(writeOnly: $this->properties()))->record(schema: $this->writeOnlySchema(), changed: $changed);

		$this->assertSame(['old' => 'Platform A', 'new' => 'Platform B'], $stored['name']);
		$this->assertSame(['old' => WriteOnlyChangeSets::MARKER, 'new' => WriteOnlyChangeSets::MARKER], $stored['secret']);
		$this->assertSame(['config.auth.key'], $stored[WriteOnlyChangeSets::CHANGED_PATHS]);
		$this->assertSame('https://a.example', $stored['config']['new']['url']);
		$this->assertStringNotContainsString('secret-value', (string)json_encode($stored));
		$this->assertStringNotContainsString('nested-value', (string)json_encode($stored));
	}//end testStoredEntryKeepsAMarkerNotTheValue()

	/**
	 * An unchanged nested writeOnly value is not listed as changed, and an
	 * unchanged writeOnly property gets no marker.
	 *
	 * @return void
	 */
	public function testUnchangedWriteOnlyValuesAreNotMarked(): void {
		$changed = [
			'config' => [
				'old' => ['url' => 'https://a.example', 'auth' => ['key' => 'same-value']],
				'new' => ['url' => 'https://b.example', 'auth' => ['key' => 'same-value']],
			],
		];

		$stored = (new WriteOnlyChangeSets(writeOnly: $this->properties()))->record(schema: $this->writeOnlySchema(), changed: $changed);

		$this->assertArrayNotHasKey(WriteOnlyChangeSets::CHANGED_PATHS, $stored);
		$this->assertArrayNotHasKey('secret', $stored);
		$this->assertStringNotContainsString('same-value', (string)json_encode($stored));
	}//end testUnchangedWriteOnlyValuesAreNotMarked()

	/**
	 * The masker over the writeOnly schema, or over the schemas the mapper reads.
	 *
	 * @param SchemaMapperInterface|null $mapper The schema reader; the writeOnly schema when null.
	 *
	 * @return ExplicitRevealTrailMasker
	 */
	private function masker(?SchemaMapperInterface $mapper = null): ExplicitRevealTrailMasker {
		if ($mapper === null) {
			$mapper = $this->createMock(SchemaMapperInterface::class);
			$mapper->method('find')->willReturn($this->writeOnlySchema());
		}

		return new ExplicitRevealTrailMasker(schemaMapper: $mapper, properties: $this->properties());
	}//end masker()

	/**
	 * A schema with a writeOnly `secret` and a declared writeOnly path `config.auth.key`.
	 *
	 * @return Schema
	 */
	private function writeOnlySchema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name' => ['type' => 'string'],
				'secret' => ['type' => 'string', 'writeOnly' => true],
				'config' => ['type' => 'object'],
			]
		);
		$schema->setConfiguration([Schema::WRITEONLY_PATHS_ANNOTATION => ['config.auth.key']]);

		return $schema;
	}//end writeOnlySchema()

	/**
	 * The object read's property handler, which owns the writeOnly strip.
	 *
	 * @return PropertyRbacHandler
	 */
	private function properties(): PropertyRbacHandler {
		$userSession  = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller($userSession, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($userSession, $groupManager)),
			logger: new NullLogger()
		);
	}//end properties()
}//end class
