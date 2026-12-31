<?php

/**
 * ConfigurationValueMapper's layer reads and its create/save, on a migrated in-memory SQLite table.
 *
 * A layer is read for one reference (or the reference-less row), optionally
 * narrowed to a key prefix in which `_` and `%` are literal; the whole layer
 * is read grouped by reference; a created value gets a uuid and timestamps,
 * a saved value a new updated stamp.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use DateTime;
use OCA\OpenRegister\Db\ConfigurationValue;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ConfigurationValueMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress::class)]
final class ConfigurationValueMapperLayerTest extends TestCase {

	private const TABLE = 'openregister_config_values';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var ConfigurationValueMapper
	 */
	private ConfigurationValueMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper   = new ConfigurationValueMapper($this->database->idbConnection());

		$rows = [
			[1, 'organisation', 'org-1', 'mail.sender'],
			[2, 'organisation', 'org-1', 'mail_sender'],
			[3, 'organisation', 'org-1', 'archive.years'],
			[4, 'organisation', 'org-2', 'mail.sender'],
			[5, 'organisation', null, 'mail.footer'],
			[6, 'instance', null, 'mail.sender'],
			[7, 'organisation', 'org-1', 'mailbox'],
		];
		foreach ($rows as [$id, $layer, $ref, $key]) {
			$this->database->insert(
				self::TABLE,
				['id' => $id, 'layer' => $layer, 'layer_ref' => $ref, 'config_key' => $key, 'config_value' => '{"v":' . $id . '}']
			);
		}
	}//end setUp()

	private static function ids(array $values): array {
		return array_map(static fn (ConfigurationValue $v): int => (int) $v->getId(), $values);
	}//end ids()

	public function testALayerIsReadForOneReferenceInKeyOrder(): void {
		$this->assertSame([3, 1, 2, 7], self::ids($this->mapper->findAtLayer('organisation', 'org-1')));
		$this->assertSame([5], self::ids($this->mapper->findAtLayer('organisation', null)), 'no reference reads the reference-less row only');
		$this->assertSame([6], self::ids($this->mapper->findAtLayer('instance', null)));
	}//end testALayerIsReadForOneReferenceInKeyOrder()

	public function testAPrefixNarrowsTheKeysWithItsWildcardsTakenLiterally(): void {
		// The mail_sender and mailbox keys do not start with 'mail.'.
		$this->assertSame([1], self::ids($this->mapper->findAtLayer('organisation', 'org-1', 'mail.')));
		$this->assertSame([2], self::ids($this->mapper->findAtLayer('organisation', 'org-1', 'mail_')), 'the underscore matches only itself');
		$this->assertSame([3, 1, 2, 7], self::ids($this->mapper->findAtLayer('organisation', 'org-1', '')), 'an empty prefix narrows nothing');
	}//end testAPrefixNarrowsTheKeysWithItsWildcardsTakenLiterally()

	public function testTheWholeLayerIsReadGroupedByReference(): void {
		$this->assertSame([5, 3, 1, 2, 7, 4], self::ids($this->mapper->findAllAtLayer('organisation')));
	}//end testTheWholeLayerIsReadGroupedByReference()

	public function testACreatedValueGetsAUuidAndTimestampsAndKeepsAGivenOne(): void {
		$created = $this->mapper->createFromArray(
			['layer' => 'organisation', 'layerRef' => 'org-3', 'configKey' => 'mail.sender', 'configValue' => ['a' => 1]]
		);

		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $created->getUuid());
		$this->assertNotNull($created->getCreated());
		$this->assertNotNull($created->getUpdated());
		$this->assertSame(['a' => 1], $this->mapper->findAtAddress(new ConfigurationAddress('organisation', 'org-3', 'mail.sender'))?->getConfigValue());

		$kept = $this->mapper->createFromArray(
			['uuid' => 'fixed-uuid', 'layer' => 'instance', 'configKey' => 'x', 'created' => new DateTime('2026-01-01')]
		);
		$this->assertSame('fixed-uuid', $kept->getUuid());
		$this->assertSame('2026-01-01', $kept->getCreated()?->format('Y-m-d'));
	}//end testACreatedValueGetsAUuidAndTimestampsAndKeepsAGivenOne()

	public function testASavedValueIsWrittenWithANewUpdatedStamp(): void {
		$value = $this->mapper->findAtAddress(new ConfigurationAddress('organisation', 'org-1', 'archive.years'));
		$value->setConfigValue(['years' => 20]);
		$value->setUpdated(new DateTime('2000-01-01'));

		$saved = $this->mapper->save($value);

		$this->assertGreaterThan(new DateTime('2026-01-01'), $saved->getUpdated());
		$this->assertSame(['years' => 20], $this->mapper->findAtAddress(new ConfigurationAddress('organisation', 'org-1', 'archive.years'))?->getConfigValue());
	}//end testASavedValueIsWrittenWithANewUpdatedStamp()
}//end class
