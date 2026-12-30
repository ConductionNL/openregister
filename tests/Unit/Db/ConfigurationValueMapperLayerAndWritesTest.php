<?php

/**
 * ConfigurationValueMapper: reads of a whole layer, and the three writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ConfigurationValue;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * findAtLayer(), findAllAtLayer(), createFromArray(), save() and remove(); findAtAddress() has its own test.
 */
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationValueMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
final class ConfigurationValueMapperLayerAndWritesTest extends TestCase {
	use RecordsQueries;

	public function testALayerWithARefAndAPrefixReadsTheMatchingKeysInOrder(): void {
		(new ConfigurationValueMapper($this->recordingDb()))->findAtLayer('tenant', 'org-1', 'mail_');

		$this->assertSame(
			'select(*) from(openregister_config_values) where(eq(layer, :p0)) orderBy(config_key, ASC) andWhere(eq(layer_ref, :p1)) andWhere(like(config_key, :p2)) executeQuery()',
			$this->sql()
		);
		$this->assertSame(['tenant', 'org-1', 'mail\_%'], $this->boundValues(), 'the prefix is escaped, then matched as a prefix');
	}//end testALayerWithARefAndAPrefixReadsTheMatchingKeysInOrder()

	public function testALayerWithoutARefMatchesRowsWithoutOneAndAnEmptyPrefixFiltersNothing(): void {
		$mapper = new ConfigurationValueMapper($this->recordingDb());
		$mapper->findAtLayer('instance', null);
		$mapper->findAtLayer('instance', null, '');

		$expected = 'select(*) from(openregister_config_values) where(eq(layer, :p%d)) orderBy(config_key, ASC) andWhere(isNull(layer_ref)) executeQuery()';
		$this->assertSame(sprintf($expected, 0), $this->sql(0));
		$this->assertSame(sprintf($expected, 1), $this->sql(1));
	}//end testALayerWithoutARefMatchesRowsWithoutOneAndAnEmptyPrefixFiltersNothing()

	public function testAllOfALayerIsReadPerRefThenKey(): void {
		$this->results[] = [['id' => 1, 'layer_ref' => 'a'], ['id' => 2, 'layer_ref' => 'b']];

		$values = (new ConfigurationValueMapper($this->recordingDb()))->findAllAtLayer('tenant');

		$this->assertCount(2, $values);
		$this->assertSame(
			'select(*) from(openregister_config_values) where(eq(layer, :p0)) orderBy(layer_ref, ASC) addOrderBy(config_key, ASC) executeQuery()',
			$this->sql()
		);
	}//end testAllOfALayerIsReadPerRefThenKey()

	public function testCreateFillsUuidAndTimestampsButKeepsGivenOnes(): void {
		$mapper = new ConfigurationValueMapper($this->recordingDb());

		$fresh = $mapper->createFromArray(['layer' => 'instance', 'configKey' => 'k', 'configValue' => ['v' => 1]]);
		$given = $mapper->createFromArray(['layer' => 'instance', 'configKey' => 'k', 'uuid' => 'cv-1', 'created' => new DateTime('2020-01-01')]);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $fresh->getUuid());
		$this->assertNotNull($fresh->getCreated());
		$this->assertNotNull($fresh->getUpdated());
		$this->assertSame(42, $fresh->getId(), 'inserted');
		$this->assertSame('cv-1', $given->getUuid());
		$this->assertSame('2020-01-01', $given->getCreated()?->format('Y-m-d'));
		$this->assertNotSame('2020-01-01', $given->getUpdated()?->format('Y-m-d'), 'updated is always now');
		$this->assertStringStartsWith('insert(openregister_config_values)', $this->sql(0));
	}//end testCreateFillsUuidAndTimestampsButKeepsGivenOnes()

	public function testSaveStampsUpdatedAndRemoveDeletes(): void {
		$mapper = new ConfigurationValueMapper($this->recordingDb());
		$value = new ConfigurationValue();
		$value->setId(7);
		$value->setUpdated(new DateTime('2020-01-01'));
		$value->setConfigKey('k');

		$saved = $mapper->save($value);
		$mapper->remove($value);

		$this->assertNotSame('2020-01-01', $saved->getUpdated()?->format('Y-m-d'));
		$this->assertStringStartsWith('update(openregister_config_values)', $this->sql(0));
		$this->assertStringStartsWith('delete(openregister_config_values)', $this->sql(1));
	}//end testSaveStampsUpdatedAndRemoveDeletes()
}//end class
