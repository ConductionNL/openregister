<?php

/**
 * ConfigurationValueStore: instance values that are null or numbers, and an
 * undo entry without a key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationWrite;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConfigurationValueStore::class)]
#[UsesClass(ConfigurationAddress::class)]
#[UsesClass(ConfigurationWrite::class)]
final class ConfigurationValueStoreEncodeTest extends TestCase {

	/**
	 * Values and the app config text they are written as.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function values(): array {
		return [
			'null is the empty string' => [null, ''],
			'an integer is its digits' => [42, '42'],
			'a float is its text'      => [1.5, '1.5'],
		];
	}//end values()

	/**
	 * An instance value is written to app config as text.
	 *
	 * @param mixed  $value    The value written.
	 * @param string $expected The app config text.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testAnInstanceValueIsWrittenAsText(mixed $value, string $expected): void {
		$mapper = $this->createMock(ConfigurationValueMapper::class);
		$mapper->method('findAtAddress')->willReturn(null);
		$mapper->expects($this->once())->method('createFromArray');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('hasKey')->willReturn(false);
		$appConfig->expects($this->once())->method('setValueString')->with('openregister', 'limit', $expected);

		$undo = (new ConfigurationValueStore($mapper, $appConfig))->write(
			new ConfigurationAddress(layer: ConfigurationLayer::INSTANCE, layerRef: null, configKey: 'limit'),
			new ConfigurationWrite(value: $value, deploymentUuid: 'dep-1', actor: 'admin')
		);

		$this->assertFalse($undo['present']);
	}//end testAnInstanceValueIsWrittenAsText()

	/**
	 * An instance undo entry without a key restores nothing.
	 *
	 * @return void
	 */
	public function testAnUndoEntryWithoutKeyRestoresNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('deleteKey');
		$appConfig->expects($this->never())->method('setValueString');

		$store = new ConfigurationValueStore($this->createMock(ConfigurationValueMapper::class), $appConfig);

		$this->assertSame(0, $store->restore([['layer' => ConfigurationLayer::INSTANCE, 'key' => '', 'present' => true, 'raw' => 'x']]));
	}//end testAnUndoEntryWithoutKeyRestoresNothing()
}//end class
