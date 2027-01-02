<?php

/**
 * ConfigurationServiceRegistrar as the Configuration area's one bootstrap entry: its contracts and
 * mappers steps register exactly what the registrars they stand for register, and Application calls
 * the steps where it called those registrars, so the registration order is unchanged.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapperRegistrar;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceRegistrar;
use OCA\OpenRegister\Service\ContractBindingsRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ConfigurationServiceRegistrar::class)]
final class ConfigurationServiceRegistrarAreaEntryTest extends TestCase {

	/**
	 * The application bootstrap source.
	 *
	 * @var string
	 */
	private const APPLICATION = __DIR__ . '/../../../../lib/AppInfo/Application.php';

	/**
	 * The contracts step registers the same aliases as ContractBindingsRegistrar.
	 *
	 * @return void
	 */
	public function testContractsRegistersWhatContractBindingsRegistrarRegisters(): void {
		$step   = new RecordingRegistrationContext();
		$direct = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::contracts(context: $step);
		ContractBindingsRegistrar::register(context: $direct);

		$this->assertNotSame([], $direct->aliases);
		$this->assertSame($this->shape(context: $direct), $this->shape(context: $step));
	}//end testContractsRegistersWhatContractBindingsRegistrarRegisters()

	/**
	 * The mappers step registers the same mapper bindings as ConfigurationMapperRegistrar.
	 *
	 * @return void
	 */
	public function testMappersRegistersWhatTheMapperRegistrarRegisters(): void {
		$step   = new RecordingRegistrationContext();
		$direct = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::mappers(context: $step);
		ConfigurationMapperRegistrar::register(context: $direct);

		$this->assertNotSame([[], [], []], $this->shape(context: $direct));
		$this->assertSame($this->shape(context: $direct), $this->shape(context: $step));
	}//end testMappersRegistersWhatTheMapperRegistrarRegisters()

	/**
	 * Application names the Configuration area through ConfigurationServiceRegistrar only, and calls its steps
	 * at the points it called the three area registrars, so the order of registration is kept.
	 *
	 * @return void
	 */
	public function testApplicationCallsTheStepsInTheOriginalOrder(): void {
		$code = (string) file_get_contents(self::APPLICATION);

		foreach (['ContractBindingsRegistrar', 'ConfigurationMapperRegistrar'] as $old) {
			$this->assertStringNotContainsString($old, $code, $old . ' is named in Application');
		}

		$order = [
			'ConfigurationServiceRegistrar::contracts(',
			'PlatformServiceRegistrar::register(',
			'PlatformMapperRegistrar::register(',
			'ConfigurationServiceRegistrar::mappers(',
			'ComplianceMapperRegistrar::register(',
			'MapperRegistrar::register(context: $context);' . "\n\t\tConfigurationServiceRegistrar::register(",
			'IntegrationsBootstrap::register(',
		];
		$positions = array_map(
			function (string $call) use ($code): int {
				$position = strpos($code, $call);
				$this->assertNotFalse($position, $call . ' is not called in Application');
				return (int) $position;
			},
			$order
		);
		$sorted = $positions;
		sort($sorted);
		$this->assertSame($sorted, $positions, 'the Configuration steps moved in the registration order');
	}//end testApplicationCallsTheStepsInTheOriginalOrder()

	/**
	 * What a context recorded, without the factories (closures cannot be compared).
	 *
	 * @param RecordingRegistrationContext $context The recording context.
	 *
	 * @return array{0: array<int, string>, 1: array<int, mixed>, 2: array<int, mixed>} Service names, aliases, listeners.
	 */
	private function shape(RecordingRegistrationContext $context): array {
		return [$context->services, $context->aliases, $context->listeners];
	}//end shape()
}//end class
