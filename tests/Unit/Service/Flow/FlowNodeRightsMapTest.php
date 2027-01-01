<?php

/**
 * The admin map of node rights, read from and written to app config.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeRightsMap;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsMap::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowNodeRightsMapTest extends TestCase {

	/**
	 * A map over a stored value.
	 *
	 * @param string $stored The stored JSON.
	 *
	 * @return FlowNodeRightsMap
	 */
	private function mapOver(string $stored): FlowNodeRightsMap {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('openregister', 'flow_node_rights', '{}')->willReturn($stored);

		return new FlowNodeRightsMap(appConfig: $config);
	}//end mapOver()

	/**
	 * Only entries with a non-empty type and a null or non-empty right are kept.
	 *
	 * @return void
	 */
	public function testReadKeepsOnlyWellFormedEntries(): void {
		$map = $this->mapOver('{"a.node":"admin","b.node":null,"c.node":"","d.node":5,"":"x"}');

		$this->assertSame(['a.node' => 'admin', 'b.node' => null], $map->read());
	}//end testReadKeepsOnlyWellFormedEntries()

	/**
	 * Stored text that is no JSON object reads as an empty map.
	 *
	 * @return void
	 */
	public function testReadOfGarbageIsEmpty(): void {
		$this->assertSame([], $this->mapOver('not json')->read());
		$this->assertSame([], $this->mapOver('"text"')->read());
	}//end testReadOfGarbageIsEmpty()

	/**
	 * Writing stores the map as a JSON object under the config key, an empty one as {}.
	 *
	 * @return void
	 */
	public function testWriteStoresAJsonObject(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->exactly(2))->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				static $calls = 0;
				$this->assertSame('openregister', $app);
				$this->assertSame(FlowNodeRightsMap::CONFIG_KEY, $key);
				$expected = ['{"a.node":"admin"}', '{}'];
				$this->assertSame($expected[$calls++], $value);

				return true;
			}
		);

		$map = new FlowNodeRightsMap(appConfig: $config);
		$map->write(map: ['a.node' => 'admin']);
		$map->write(map: []);
	}//end testWriteStoresAJsonObject()
}//end class
