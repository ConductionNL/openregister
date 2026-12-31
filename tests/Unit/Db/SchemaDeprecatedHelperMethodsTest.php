<?php

/**
 * The Schema helper methods that named Core classes are gone; their Core replacements answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `getUpsertKeys()`, `getLinkRoles()`, `getPartyKinds()` and `declaredActionNames()` are removed
 * (functional-areas-depend-in-one-direction 2.1), and so is `validateAuthorization()`: the Core
 * `ConfigurationCheck` validates the authorization block when the schema is written.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class SchemaDeprecatedHelperMethodsTest extends TestCase {

	/**
	 * Configurations that exercise the upsert keys and the vocabularies.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function configurations(): array {
		return [
			'none' => [null],
			'empty' => [[]],
			'refuse, report and legacy' => [
				[
					'unique' => ['zaaknummer', 'gemeentecode'],
					'uniqueConstraints' => [
						'nummer' => ['properties' => ['zaaknummer'], 'action' => 'refuse'],
						'melding' => ['properties' => ['gemeentecode'], 'action' => 'report'],
					],
				],
			],
			'vocabularies' => [
				[
					'linkRoles' => ['behandelaar', ['key' => 'aanvrager', 'label' => 'Aanvrager', 'description' => 'Wie het vroeg']],
					'partyKinds' => [['key' => 'persoon', 'label' => 'Persoon', 'roles' => ['aanvrager']], 'organisatie'],
				],
			],
		];
	}//end configurations()

	/**
	 * A schema with this configuration.
	 *
	 * @param array<string, mixed>|null $configuration The configuration.
	 *
	 * @return Schema
	 */
	private function schema(?array $configuration): Schema {
		$schema = new Schema();
		$schema->setProperties(['zaaknummer' => ['type' => 'string'], 'gemeentecode' => ['type' => 'string']]);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * The entity and its contract no longer declare the removed helper methods.
	 *
	 * Their callers ask `UniqueConstraintEvaluator::upsertKeys()` and
	 * `VocabularyEntries::configuredVocabulary()` with the schema's configuration,
	 * so the Kernel entity no longer names those Core classes.
	 *
	 * @return void
	 */
	public function testTheRemovedMethodsAreGone(): void {
		foreach (['getUpsertKeys', 'getLinkRoles', 'getPartyKinds', 'declaredActionNames'] as $name) {
			$this->assertFalse(method_exists(Schema::class, $name), $name);
			$this->assertFalse(method_exists(SchemaInterface::class, $name), $name);
		}
	}//end testTheRemovedMethodsAreGone()

	/**
	 * The configured vocabularies read from the schema's configuration.
	 *
	 * @param array<string, mixed>|null $configuration The configuration.
	 *
	 * @return void
	 */
	#[DataProvider('configurations')]
	public function testVocabulariesReadTheConfiguration(?array $configuration): void {
		$schema  = $this->schema(configuration: $configuration);
		$entries = new VocabularyEntries();

		$this->assertSame(
			$entries->configuredVocabulary(configuration: $configuration, config: 'linkRoles'),
			$entries->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'linkRoles')
		);
		$this->assertSame(
			$entries->configuredVocabulary(configuration: $configuration, config: 'partyKinds'),
			$entries->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'partyKinds')
		);
	}//end testVocabulariesReadTheConfiguration()

	/**
	 * Only `refuse` constraints are upsert keys, legacy first, in declaration order.
	 *
	 * @return void
	 */
	public function testUpsertKeysAreTheRefuseConstraints(): void {
		$keys = (new UniqueConstraintEvaluator())->upsertKeys(configuration: self::configurations()['refuse, report and legacy'][0]);

		$this->assertSame(['zaaknummer+gemeentecode', 'nummer'], $keys);
		$this->assertSame([], (new UniqueConstraintEvaluator())->upsertKeys(configuration: null));
	}//end testUpsertKeysAreTheRefuseConstraints()

	/**
	 * The entity no longer constructs these Core helpers; neither it nor its Kernel contract declares them.
	 *
	 * @return void
	 */
	public function testTheRemovedEntityMethodsAreGone(): void {
		foreach (['getUpsertKeys', 'getLinkRoles', 'getPartyKinds', 'declaredActionNames', 'validateAuthorization'] as $name) {
			$this->assertFalse(method_exists(Schema::class, $name), $name);
			$this->assertFalse(method_exists(\OCA\OpenRegister\Kernel\Contracts\SchemaInterface::class, $name), $name);
		}
	}//end testTheRemovedEntityMethodsAreGone()
}//end class
