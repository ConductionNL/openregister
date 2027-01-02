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
use OCA\OpenRegister\Kernel\Contracts\Core\AppConfigurationImportInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaShape;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\MigrationService;
use OCA\OpenRegister\Kernel\Contracts\OasRequestValidatorInterface;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail;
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
		self::assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[RowStoreInterface::class] ?? null);
		self::assertTrue(method_exists(RowStoreInterface::class, 'insertAuditTrails'));
	}//end testTheRowStoreResolvesToTheAuditTrailMapper()

	/**
	 * Configuration binds the Kernel import port to its own importer interface;
	 * Core's map no longer names that interface.
	 *
	 * @return void
	 */
	public function testConfigurationBindsTheImportPort(): void {
		self::assertSame(AppConfigurationImporterInterface::class, ContractBindings::bindings()[AppConfigurationImportInterface::class] ?? null);
		self::assertArrayNotHasKey(AppConfigurationImportInterface::class, CoreServiceBindings::BINDINGS);
	}//end testConfigurationBindsTheImportPort()

	/**
	 * The Kernel import port offers only importApp(AppImport): the forced import
	 * is a property of the value, not a boolean argument.
	 *
	 * @return void
	 */
	public function testTheImportPortTakesNoForceFlag(): void {
		$methods = array_map(
			callback: static fn (\ReflectionMethod $method): string => $method->getName(),
			array: (new \ReflectionClass(objectOrClass: AppConfigurationImportInterface::class))->getMethods()
		);

		self::assertSame(expected: ['importApp'], actual: $methods);
	}//end testTheImportPortTakesNoForceFlag()

	/**
	 * The import steps take their shape validator through the Kernel port.
	 *
	 * @return void
	 */
	public function testTheShapeCheckTakesTheValidatorPort(): void {
		$validator = $this->createMock(OasRequestValidatorInterface::class);
		$steps     = SchemaImportSteps::checkingShape(shapeValidator: $validator, shippedGuard: null, installer: null);
		self::assertSame($validator, $steps->shapeValidator);
	}//end testTheShapeCheckTakesTheValidatorPort()

	/**
	 * The callers and the type each constructor parameter now takes.
	 *
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function callers(): array {
		return [
			'counted import catalog' => [CountedRegisterImport::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'migration catalog' => [MigrationService::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'shipped guard audit' => [ShippedAuditTrail::class, 'audit', RowStoreInterface::class],
			'import steps shape validator' => [SchemaImportSteps::class, 'shapeValidator', OasRequestValidatorInterface::class],
			'imported schema shape validator' => [ImportedSchemaShape::class, 'validator', OasRequestValidatorInterface::class],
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
