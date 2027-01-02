<?php

/**
 * Unit tests for StoreOutcome.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Controller\GenericDashboardController;
use OCA\OpenRegister\AppHost\Controller\GenericSettingsController;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsServiceInterface;
use OCA\OpenRegister\AppHost\Service\GenericStoreService;
use OCA\OpenRegister\AppHost\Service\StoreOutcome;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The store outcomes keep their wire values, and the settings controllers type against the contract.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
class StoreOutcomeTest extends TestCase {

	/**
	 * The wire value of every outcome, as clients read it.
	 */
	private const WIRE = [
		'OK'              => 'ok',
		'NOT_CONFIGURED'  => 'not_configured',
		'UNREACHABLE'     => 'store_unreachable',
		'INVALID'         => 'store_invalid_response',
		'RATE_LIMITED'    => 'rate_limited',
		'REJECTED'        => 'store_rejected',
		'TOO_LARGE'       => 'too_large',
		'NOT_PUBLISHABLE' => 'not_publishable',
	];

	/**
	 * Every outcome keeps its wire value, and the old constant on the service is the same value.
	 *
	 * @return void
	 */
	public function testEveryOutcomeKeepsItsWireValueAndItsOldName(): void {
		$this->assertSame(self::WIRE, (new ReflectionClass(StoreOutcome::class))->getConstants());
		foreach (self::WIRE as $name => $value) {
			$this->assertSame($value, constant(GenericStoreService::class.'::OUTCOME_'.$name), $name);
		}
	}//end testEveryOutcomeKeepsItsWireValueAndItsOldName()

	/**
	 * The generic settings and dashboard controllers take the settings contract, which the service implements.
	 *
	 * @return void
	 */
	public function testTheSettingsControllersTypeAgainstTheContract(): void {
		$this->assertTrue(is_subclass_of(AppHostSettingsService::class, AppHostSettingsServiceInterface::class));
		$this->assertSame(AppHostSettingsServiceInterface::class, self::typeOf(GenericSettingsController::class, 'settingsService'));
		$this->assertSame(AppHostSettingsServiceInterface::class, self::typeOf(GenericDashboardController::class, 'settings'));
	}//end testTheSettingsControllersTypeAgainstTheContract()

	/**
	 * The declared class of a constructor parameter.
	 *
	 * @param string $class The class.
	 * @param string $name  The parameter.
	 *
	 * @return string|null The type name, or null.
	 */
	private static function typeOf(string $class, string $name): ?string {
		$parameters = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
		foreach ($parameters as $parameter) {
			if ($parameter instanceof ReflectionParameter && $parameter->getName() === $name) {
				$type = $parameter->getType();
				if ($type instanceof ReflectionNamedType) {
					return $type->getName();
				}

				return null;
			}
		}

		return null;
	}//end typeOf()
}//end class
