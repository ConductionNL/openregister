<?php

/**
 * The role interfaces CredentialBrokerInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInjectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerRequestInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each role is part of the broker port and of CredentialBrokerService, is bound to the service, and
 * the roles together declare every method of the port exactly once.
 */
final class CredentialBrokerRolesTest extends TestCase {

	private const ROLES = [
		CredentialBrokerInjectionInterface::class,
		CredentialBrokerRequestInterface::class,
		CredentialBrokerStoreInterface::class,
	];

	/**
	 * One case per role.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function roles(): array {
		$cases = [];
		foreach (self::ROLES as $role) {
			$cases[$role] = [$role];
		}

		return $cases;
	}//end roles()

	#[DataProvider('roles')]
	public function testTheRoleIsPartOfThePortAndTheService(string $role): void {
		self::assertContains($role, class_implements(CredentialBrokerInterface::class));
		self::assertContains($role, class_implements(CredentialBrokerService::class));
	}//end testTheRoleIsPartOfThePortAndTheService()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheService(string $role): void {
		self::assertSame(CredentialBrokerService::class, IntegrationWiring::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheService()

	public function testTheRolesPartitionThePort(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(CredentialBrokerInterface::class))->getMethods()
		);
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertCount(count($all), array_unique($declared));
	}//end testTheRolesPartitionThePort()
}//end class
