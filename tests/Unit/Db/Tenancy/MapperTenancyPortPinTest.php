<?php

/**
 * Pins that the mappers outside Core reach tenancy only through Core's port.
 *
 * AgentMapper, EndpointMapper, FederatedShareMapper, MappingMapper, SourceMapper
 * and WebhookMapper used MultiTenancyTrait directly. Since Y51 they take
 * MapperTenancyInterface and call its organisation filter, organisation
 * stamping, organisation access check and RBAC check on the copy bound to their
 * own table. This test fails when one of them takes the trait back, stops
 * taking the port, binds it to another table, or calls one of the four checks
 * on itself instead of on the port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Tenancy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Tenancy;

use OCA\OpenRegister\Db\EndpointMapper;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\MultiTenancyTrait;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Each ported mapper takes the port, binds it to its table, and calls the checks on it.
 */
final class MapperTenancyPortPinTest extends TestCase {

	/**
	 * The ported mappers and their tables.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function mappers(): array {
		return [
			'agents'           => [AgentMapper::class, 'openregister_agents'],
			'endpoints'        => [EndpointMapper::class, 'openregister_endpoints'],
			'federated shares' => [FederatedShareMapper::class, 'openregister_federated_shares'],
			'mappings'         => [MappingMapper::class, 'openregister_mappings'],
			'sources'          => [SourceMapper::class, 'openregister_sources'],
			'webhooks'         => [WebhookMapper::class, 'openregister_webhooks'],
		];
	}//end mappers()

	/**
	 * The mapper takes the port, not the trait, and binds it to its own table.
	 *
	 * @param class-string $class The mapper.
	 * @param string       $table Its table.
	 *
	 * @return void
	 */
	#[DataProvider('mappers')]
	public function testTheMapperTakesThePortAndBindsItToItsTable(string $class, string $table): void {
		$reflection = new ReflectionClass($class);
		$traits     = [];
		for ($at = $reflection; $at !== false; $at = $at->getParentClass()) {
			$traits = array_merge($traits, $at->getTraitNames());
		}

		$this->assertNotContains(MultiTenancyTrait::class, $traits, $class . ' uses MultiTenancyTrait again');

		$this->assertContains(MapperTenancyInterface::class, self::constructorTypes(class: $class), $class . ' does not take the tenancy port');

		$source = (string)file_get_contents((string)$reflection->getFileName());
		$this->assertMatchesRegularExpression(
			'/(\$|->)tenancy->forTable\(\s*tableName:\s*\'' . preg_quote($table, '/') . '\'/',
			$source,
			$class . ' does not bind the port to ' . $table
		);
	}//end testTheMapperTakesThePortAndBindsItToItsTable()

	/**
	 * The types a constructor asks for, including those of a parameter bundle such as TenantedTable.
	 *
	 * @param class-string $class The class.
	 *
	 * @return list<string>
	 */
	private static function constructorTypes(string $class): array {
		$types = [];
		foreach (((new ReflectionClass($class))->getConstructor()?->getParameters() ?? []) as $param) {
			$type = $param->getType();
			if ($type instanceof ReflectionNamedType === false) {
				continue;
			}

			$types[] = $type->getName();
			if ($type->isBuiltin() === false && class_exists($type->getName()) === true) {
				foreach (((new ReflectionClass($type->getName()))->getConstructor()?->getParameters() ?? []) as $inner) {
					$innerType = $inner->getType();
					if ($innerType instanceof ReflectionNamedType === true) {
						$types[] = $innerType->getName();
					}
				}
			}
		}

		return $types;
	}//end constructorTypes()

	/**
	 * Every organisation filter, stamping, access check and RBAC check goes through the port.
	 *
	 * @param class-string $class The mapper.
	 * @param string       $table Its table (unused here).
	 *
	 * @return void
	 */
	#[DataProvider('mappers')]
	public function testEveryTenancyCheckGoesThroughThePort(string $class, string $table): void {
		$source = (string)file_get_contents((string)(new ReflectionClass($class))->getFileName());
		$checks = ['applyOrganisationScope', 'setOrganisationOnCreate', 'verifyOrganisationAccess', 'verifyRbacPermission'];
		$called = 0;
		foreach ($checks as $check) {
			$this->assertDoesNotMatchRegularExpression(
				'/\$this->' . $check . '\(/',
				$source,
				$class . ' calls ' . $check . ' on itself instead of on the port'
			);
			$called += preg_match_all('/\$this->tenancy->' . $check . '\(/', $source);
		}

		$this->assertGreaterThan(0, $called, $class . ' makes no tenancy check at all');
	}//end testEveryTenancyCheckGoesThroughThePort()
}//end class
