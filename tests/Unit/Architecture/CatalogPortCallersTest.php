<?php

/**
 * Callers outside Core hold the register and schema catalogue as its Kernel port.
 *
 * RegisterSchemaCatalogInterface (Kernel) declares the three accessors these
 * callers use, and Core's map binds it to the same LazySchemaCatalog as Core's
 * own SchemaCatalogInterface, so the instance does not change. A caller that
 * types against the Core interface again brings a cross-area reference back;
 * this test pins every caller this change moved.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\LazySchemaCatalog;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * @coversNothing
 */
final class CatalogPortCallersTest extends TestCase {

	/**
	 * The callers outside Core that hold the catalogue.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function callers(): array {
		return [
			'ApplicationRegister' => [\OCA\OpenRegister\AppHost\Scheduling\ApplicationRegister::class],
			'CalculationsController' => [\OCA\OpenRegister\Controller\CalculationsController::class],
			'CalculationsControllerServices' => [\OCA\OpenRegister\Controller\Support\CalculationsControllerServices::class],
			'EntityRelationsMappers' => [\OCA\OpenRegister\Controller\Support\EntityRelationsMappers::class],
			'SeedAppVirtualSchemas' => [\OCA\OpenRegister\Repair\SeedAppVirtualSchemas::class],
			'SeedDirectoryVirtualSchemas' => [\OCA\OpenRegister\Repair\SeedDirectoryVirtualSchemas::class],
			'VirtualRegisterSeed' => [\OCA\OpenRegister\Repair\VirtualRegisterSeed::class],
			'ObjectsProvider' => [\OCA\OpenRegister\Search\ObjectsProvider::class],
			'AuditQueryService' => [\OCA\OpenRegister\Service\AuditQueryService::class],
			'SchemaShareableConfigScanner' => [\OCA\OpenRegister\Service\Config\SchemaShareableConfigScanner::class],
			'PartyService' => [\OCA\OpenRegister\Service\Party\PartyService::class],
			'ProcessingLogService' => [\OCA\OpenRegister\Service\ProcessingLogService::class],
			'SurveyRecords' => [\OCA\OpenRegister\Service\Survey\SurveyRecords::class],
			'TaskSubjectLocator' => [\OCA\OpenRegister\Service\Task\TaskSubjectLocator::class],
		];
	}//end callers()

	/**
	 * The caller types its catalogue against the Kernel port and never against Core's interface.
	 *
	 * @param class-string $caller The calling class.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerHoldsTheKernelPort(string $caller): void {
		$types = [];
		$class = new ReflectionClass($caller);
		foreach ($class->getProperties() as $property) {
			$types[] = $property->getType();
		}

		foreach (($class->getConstructor()?->getParameters() ?? []) as $parameter) {
			$types[] = $parameter->getType();
		}

		$names = [];
		foreach ($types as $type) {
			if ($type instanceof ReflectionNamedType) {
				$names[] = $type->getName();
			}
		}

		$this->assertContains(needle: RegisterSchemaCatalogInterface::class, haystack: $names);
		$this->assertNotContains(needle: SchemaCatalogInterface::class, haystack: $names);
	}//end testTheCallerHoldsTheKernelPort()

	/**
	 * The port is bound to the same lazy catalogue as Core's own interface.
	 *
	 * @return void
	 */
	public function testThePortAndCoresInterfaceShareOneImplementation(): void {
		$this->assertSame(expected: LazySchemaCatalog::class, actual: DbRegistrar::BINDINGS[RegisterSchemaCatalogInterface::class] ?? null);
		$this->assertSame(expected: LazySchemaCatalog::class, actual: DbRegistrar::BINDINGS[SchemaCatalogInterface::class] ?? null);
		$this->assertTrue(condition: is_subclass_of(object_or_class: LazySchemaCatalog::class, class: RegisterSchemaCatalogInterface::class));
	}//end testThePortAndCoresInterfaceShareOneImplementation()
}//end class
