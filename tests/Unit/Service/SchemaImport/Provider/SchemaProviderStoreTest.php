<?php

/**
 * SchemaProviderStore unit tests.
 *
 * Presets listed with their state on a fresh instance, a custom provider
 * round trip whose list never carries the credential, preset immutability,
 * a disabled preset hidden from users, and removal with its credential.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Provider
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Provider;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Store round trip, presets and credentials.
 */
class SchemaProviderStoreTest extends TestCase {

	/**
	 * The in-memory app config values, keyed by config key.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * Which keys were written as sensitive.
	 *
	 * @var array<string, bool>
	 */
	private array $sensitive = [];

	/**
	 * The subject.
	 *
	 * @var SchemaProviderStore
	 */
	private SchemaProviderStore $store;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->values = [];
		$this->sensitive = [];

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '', bool $lazy = false): string => ($this->values[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->values[$key] = $value;
				$this->sensitive[$key] = $sensitive;
				return true;
			}
		);
		$config->method('hasKey')->willReturnCallback(
			fn (string $app, string $key, ?bool $lazy = false): bool => isset($this->values[$key])
		);
		$config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->values[$key], $this->sensitive[$key]);
			}
		);

		$this->store = new SchemaProviderStore($config, new SchemaProviderPresets());
	}//end setUp()

	/**
	 * Scenario "Presets are listed with their state": a fresh instance lists
	 * don, ggm and schemaorg with preset, kind, dialect, licence, enabled and
	 * hasSecret false.
	 *
	 * @return void
	 */
	public function testPresetsAreListedWithTheirState(): void {
		$list = array_map(static fn (SchemaProvider $p): array => $p->toArray(), $this->store->list());

		$this->assertSame(['don', 'ggm', 'schemaorg'], array_column($list, 'id'));
		$this->assertSame(['json-schema-tree', 'ggm-release', 'rdf-vocabulary'], array_column($list, 'kind'));
		$this->assertSame(['json-schema', 'ggm', 'schema.org'], array_column($list, 'dialect'));
		$this->assertSame(['don-', 'ggm-', 'schemaorg-'], array_column($list, 'slugPrefix'));
		foreach ($list as $row) {
			$this->assertSame($row['id'], $row['preset']);
			$this->assertTrue($row['enabled']);
			$this->assertFalse($row['hasSecret']);
			$this->assertNotSame('', $row['license']['spdx']);
		}
	}//end testPresetsAreListedWithTheirState()

	/**
	 * Scenario "A custom Objecttypen provider is added": the token lands in
	 * its own sensitive key, reading back shows hasSecret true, and neither
	 * the list key nor any listed record carries the token.
	 *
	 * @return void
	 */
	public function testCustomProviderRoundTripNeverListsTheSecret(): void {
		$saved = $this->store->save(
			[
				'id' => 'objecttypen-demo',
				'kind' => 'objecttypen-api',
				'title' => 'Objecttypen demo',
				'config' => ['baseUrl' => 'https://objecttypen.example.org'],
				'license' => ['spdx' => 'EUPL-1.2'],
			],
			'token-123'
		);

		$this->assertSame('objecttypen', $saved->dialect);
		$this->assertTrue($saved->hasSecret);
		$this->assertSame('', $saved->slugPrefix, 'A custom provider has no prefix by default.');
		$this->assertTrue($this->sensitive[SchemaProviderStore::SECRET_PREFIX . 'objecttypen-demo']);
		$this->assertStringNotContainsString('token-123', $this->values[SchemaProviderStore::LIST_KEY]);
		$this->assertStringNotContainsString('token-123', (string)json_encode(array_map(static fn (SchemaProvider $p): array => $p->toArray(), $this->store->list())));
		$this->assertSame('token-123', $this->store->secretFor('objecttypen-demo'));
		$this->assertSame('https://objecttypen.example.org', $this->store->get('objecttypen-demo')?->config['baseUrl']);
	}//end testCustomProviderRoundTripNeverListsTheSecret()

	/**
	 * Saving without a secret keeps it; an empty secret removes it.
	 *
	 * @return void
	 */
	public function testSecretIsKeptOrRemoved(): void {
		$record = ['id' => 'oas', 'kind' => 'openapi-document', 'title' => 'Petstore', 'config' => ['url' => 'https://example.org/oas.json']];
		$this->store->save($record, 'k');
		$this->store->save($record);
		$this->assertSame('k', $this->store->secretFor('oas'));

		$this->store->save($record, '');
		$this->assertNull($this->store->secretFor('oas'));
		$this->assertFalse($this->store->get('oas')?->hasSecret);
	}//end testSecretIsKeptOrRemoved()

	/**
	 * Scenario "A preset cannot be deleted or re-pointed": a delete and a
	 * config change are refused naming the field, and the preset is unchanged.
	 *
	 * @return void
	 */
	public function testPresetCannotBeRepointed(): void {
		try {
			$this->store->save(['id' => 'don', 'config' => ['fetchBase' => 'https://evil.example/']]);
			$this->fail('A re-pointed preset must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringStartsWith('config.fetchBase:', $e->getMessage());
		}

		$this->assertSame('https://static.developer.overheid.nl/schemas/', $this->store->get('don')?->config['fetchBase']);
		$this->assertArrayNotHasKey(SchemaProviderStore::LIST_KEY, $this->values, 'Nothing was written.');
	}//end testPresetCannotBeRepointed()

	/**
	 * Deleting a preset is refused.
	 *
	 * @return void
	 */
	public function testPresetCannotBeDeleted(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->store->delete('ggm');
	}//end testPresetCannotBeDeleted()

	/**
	 * Scenario "A non-administrator sees only enabled providers": a disabled
	 * preset is listed for admins and left out for users; only enabled is stored.
	 *
	 * @return void
	 */
	public function testDisabledPresetIsHiddenFromUsers(): void {
		$this->store->save(['id' => 'ggm', 'enabled' => false], 'ghp_x');

		$admin = array_map(static fn (SchemaProvider $p): string => $p->id, $this->store->list(includeDisabled: true));
		$user = array_map(static fn (SchemaProvider $p): string => $p->id, $this->store->list(includeDisabled: false));

		$this->assertSame(['don', 'ggm', 'schemaorg'], $admin);
		$this->assertSame(['don', 'schemaorg'], $user);
		$this->assertSame([['id' => 'ggm', 'enabled' => false]], json_decode($this->values[SchemaProviderStore::LIST_KEY], true));
	}//end testDisabledPresetIsHiddenFromUsers()

	/**
	 * Removing a custom provider removes its credential too.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheCredential(): void {
		$this->store->save(['id' => 'tree', 'kind' => 'json-schema-tree', 'title' => 'Tree', 'config' => []], 's');

		$this->assertTrue($this->store->delete('tree'));
		$this->assertNull($this->store->get('tree'));
		$this->assertNull($this->store->secretFor('tree'));
		$this->assertFalse($this->store->delete('tree'));
	}//end testDeleteRemovesTheCredential()

	/**
	 * A custom provider cannot take a preset-only kind or an invalid id.
	 *
	 * @return void
	 */
	public function testCustomKindAndIdAreValidated(): void {
		foreach ([['id' => 'x', 'kind' => 'ggm-release', 'title' => 'X'], ['id' => 'Bad Id', 'kind' => 'json-schema-url', 'title' => 'X'], ['id' => 'x', 'kind' => 'json-schema-url', 'title' => '']] as $record) {
			try {
				$this->store->save($record);
				$this->fail('Refused: ' . json_encode($record));
			} catch (InvalidArgumentException $e) {
				$this->assertMatchesRegularExpression('/^(kind|id|title):/', $e->getMessage());
			}
		}
	}//end testCustomKindAndIdAreValidated()

}//end class
