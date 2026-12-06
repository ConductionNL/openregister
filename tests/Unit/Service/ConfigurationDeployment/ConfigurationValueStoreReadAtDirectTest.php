<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationValue;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * ConfigurationValueStore::readAt called directly: below the instance the stored row is
 * the value and its provenance; at the instance app config is the authority (a key it does
 * not hold is absent even with a row), its JSON objects decoded, the row only the provenance.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ConfigurationValueStoreReadAtDirectTest extends TestCase {

	private static function row(mixed $value): ConfigurationValue {
		$row = new ConfigurationValue();
		$row->setConfigValue(['value' => $value]);
		$row->setDeploymentUuid('dep-1');
		$row->setUpdatedBy('admin');
		return $row;
	}//end row()

	private function store(?ConfigurationValue $row, array $appConfig = []): ConfigurationValueStore {
		$values = $this->createMock(ConfigurationValueMapper::class);
		$values->method('findAtAddress')->willReturn($row);
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturnCallback(static fn (string $app, string $key): bool => $app === 'openregister' && array_key_exists($key, $appConfig));
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => ($appConfig[$key] ?? $default));
		return new ConfigurationValueStore($values, $config);
	}//end store()

	public function testBelowTheInstanceTheRowIsTheValue(): void {
		$snapshot = $this->store(self::row(['limit' => 5]), ['x_key' => 'ignored'])->readAt(new ConfigurationAddress(ConfigurationLayer::REGISTER, 'reg-1', 'x_key'));

		$this->assertTrue($snapshot->present);
		$this->assertSame(['limit' => 5], $snapshot->value);
		$this->assertSame('reg-1', $snapshot->layerRef);
		$this->assertSame('dep-1', $snapshot->deploymentUuid);
		$this->assertSame('admin', $snapshot->updatedBy);
	}//end testBelowTheInstanceTheRowIsTheValue()

	public function testBelowTheInstanceNoRowIsAbsent(): void {
		$snapshot = $this->store(null)->readAt(new ConfigurationAddress(ConfigurationLayer::REGISTER, 'reg-1', 'x_key'));
		$this->assertFalse($snapshot->present);
		$this->assertNull($snapshot->deploymentUuid);
	}//end testBelowTheInstanceNoRowIsAbsent()

	public function testAtTheInstanceAppConfigIsTheValueAndTheRowTheProvenance(): void {
		$snapshot = $this->store(self::row('stale'), ['x_key' => '{"limit":5}'])->readAt(new ConfigurationAddress(ConfigurationLayer::INSTANCE, 'ignored', 'x_key'));

		$this->assertTrue($snapshot->present);
		$this->assertSame(['limit' => 5], $snapshot->value);
		$this->assertNull($snapshot->layerRef);
		$this->assertSame('dep-1', $snapshot->deploymentUuid);
	}//end testAtTheInstanceAppConfigIsTheValueAndTheRowTheProvenance()

	public function testAtTheInstanceAPlainOrEmptyValueStaysText(): void {
		$store = $this->store(null, ['a' => 'plain', 'b' => '', 'c' => '42']);
		$at = static fn (string $key): ConfigurationAddress => new ConfigurationAddress(ConfigurationLayer::INSTANCE, null, $key);

		$this->assertSame('plain', $store->readAt($at('a'))->value);
		$this->assertSame('', $store->readAt($at('b'))->value);
		$this->assertSame('42', $store->readAt($at('c'))->value);
		$this->assertNull($store->readAt($at('a'))->deploymentUuid);
	}//end testAtTheInstanceAPlainOrEmptyValueStaysText()

	public function testAtTheInstanceAKeyAppConfigDoesNotHoldIsAbsentDespiteARow(): void {
		$snapshot = $this->store(self::row('left over'))->readAt(new ConfigurationAddress(ConfigurationLayer::INSTANCE, 'ignored', 'x_key'));

		$this->assertFalse($snapshot->present);
		$this->assertNull($snapshot->layerRef);
		$this->assertSame('x_key', $snapshot->configKey);
	}//end testAtTheInstanceAKeyAppConfigDoesNotHoldIsAbsentDespiteARow()
}//end class
