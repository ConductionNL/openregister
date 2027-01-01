<?php

/**
 * ConfigurationWriteData: the data a configuration create or update writes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ConfigurationWriteData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ConfigurationWriteData::class)]
final class ConfigurationWriteDataTest extends TestCase {

	/**
	 * A new configuration drops internal params, gets a uuid, and defaults to a local source.
	 *
	 * @return void
	 */
	public function testANewConfigurationDefaultsToLocal(): void {
		$data = (new ConfigurationWriteData())->newConfigurationData(
			params: ['title' => 'Zaken', '_route' => 'x', '_csrf' => 'y', 'data' => ['raw'], 'sourceType' => '']
		);

		$this->assertInstanceOf(Uuid::class, $data['uuid']);
		$this->assertSame('local', $data['sourceType']);
		$this->assertTrue($data['isLocal']);
		$this->assertSame(['title', 'sourceType', 'uuid', 'isLocal'], array_keys($data));
	}//end testANewConfigurationDefaultsToLocal()

	/**
	 * A given uuid is kept.
	 *
	 * @return void
	 */
	public function testANewConfigurationKeepsItsUuid(): void {
		$data = (new ConfigurationWriteData())->newConfigurationData(params: ['uuid' => 'abc']);

		$this->assertSame('abc', $data['uuid']);
		$this->assertSame('local', $data['sourceType']);
	}//end testANewConfigurationKeepsItsUuid()

	/**
	 * The source type decides isLocal: local and manual are local, github, gitlab and url are not.
	 *
	 * @return void
	 */
	public function testTheSourceTypeDecidesIsLocal(): void {
		$writer = new ConfigurationWriteData();
		foreach (['local' => true, 'manual' => true, 'github' => false, 'gitlab' => false, 'url' => false] as $type => $local) {
			$this->assertSame($local, $writer->newConfigurationData(params: ['sourceType' => $type, 'isLocal' => !$local])['isLocal'], $type);
		}
	}//end testTheSourceTypeDecidesIsLocal()

	/**
	 * An unknown source type keeps a given isLocal, and defaults it to true.
	 *
	 * @return void
	 */
	public function testAnUnknownSourceTypeKeepsOrDefaultsIsLocal(): void {
		$writer = new ConfigurationWriteData();

		$this->assertFalse($writer->newConfigurationData(params: ['sourceType' => 'ftp', 'isLocal' => false])['isLocal']);
		$this->assertTrue($writer->newConfigurationData(params: ['sourceType' => 'ftp'])['isLocal']);
	}//end testAnUnknownSourceTypeKeepsOrDefaultsIsLocal()

	/**
	 * An update drops internal params and immutable fields, and enforces isLocal from a known source type.
	 *
	 * @return void
	 */
	public function testAnUpdateDropsImmutableFieldsAndEnforcesIsLocal(): void {
		$data = (new ConfigurationWriteData())->updatedConfigurationData(params: [
			'id' => 5, 'organisation' => 'o', 'owner' => 'bob', 'created' => '2026-01-01',
			'_route' => 'x', 'data' => [], 'title' => 'T', 'sourceType' => 'github', 'isLocal' => true,
		]);

		$this->assertSame(['title' => 'T', 'sourceType' => 'github', 'isLocal' => false], $data);
	}//end testAnUpdateDropsImmutableFieldsAndEnforcesIsLocal()

	/**
	 * An update without a source type, or with an unknown one, leaves isLocal as given and adds no source type.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAKnownSourceTypeLeavesIsLocal(): void {
		$writer = new ConfigurationWriteData();

		$this->assertSame(['isLocal' => true], $writer->updatedConfigurationData(params: ['isLocal' => true]));
		$this->assertSame(['sourceType' => 'ftp', 'isLocal' => true], $writer->updatedConfigurationData(params: ['sourceType' => 'ftp', 'isLocal' => true]));
		$this->assertSame(['sourceType' => 'manual'], array_diff_key($writer->updatedConfigurationData(params: ['sourceType' => 'manual']), ['isLocal' => 1]));
		$this->assertTrue($writer->updatedConfigurationData(params: ['sourceType' => 'manual', 'isLocal' => false])['isLocal']);
	}//end testAnUpdateWithoutAKnownSourceTypeLeavesIsLocal()
}//end class
