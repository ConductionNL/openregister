<?php

/**
 * Configuration callers reach Core through Kernel ports (Y15).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\MigrationService;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The audit row store is bound in Core's own map to the audit trail mapper, and
 * the Configuration callers are typed against the Kernel ports.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
class Y15ConfigurationCorePortsTest extends TestCase {

	/**
	 * The row store port resolves to the same shared mapper as Core's interface.
	 *
	 * @return void
	 */
	public function testTheRowStoreResolvesToTheAuditTrailMapper(): void {
		self::assertContains(RowStoreInterface::class, class_implements(AuditTrailMapperInterface::class));
		self::assertSame(AuditTrailMapperInterface::class, DbRegistrar::BINDINGS[RowStoreInterface::class] ?? null);
		self::assertTrue(method_exists(RowStoreInterface::class, 'insertAuditTrails'));
	}//end testTheRowStoreResolvesToTheAuditTrailMapper()

	/**
	 * The callers and the type each constructor parameter now takes.
	 *
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function callers(): array {
		return [
			'counted import catalog' => [CountedRegisterImport::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'migration catalog' => [MigrationService::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'shipped guard audit' => [ShippedConfigurationGuard::class, 'audit', RowStoreInterface::class],
		];
	}//end callers()

	/**
	 * The caller's constructor parameter is typed against the port.
	 *
	 * @param class-string $class     The caller.
	 * @param string       $parameter The constructor parameter.
	 * @param class-string $port      The type it takes.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerTakesThePort(string $class, string $parameter, string $port): void {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$type = $candidate->getType();
				self::assertInstanceOf(ReflectionNamedType::class, $type);
				self::assertSame($port, $type->getName());
				return;
			}
		}

		self::fail($class.' has no constructor parameter $'.$parameter);
	}//end testTheCallerTakesThePort()
}//end class
