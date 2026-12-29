<?php

/**
 * The role interfaces ObjectExporterInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\ExportTemplateBuilderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\SpreadsheetExporterInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ObjectExporterInterface port: both roles are extended, bound to ExportService, and no method is lost.
 */
final class ObjectExporterRolesTest extends TestCase {

	private const ROLES = [
		ExportTemplateBuilderInterface::class => ['buildTemplateCsv', 'buildTemplateSpreadsheet'],
		SpreadsheetExporterInterface::class   => ['exportToExcel'],
	];

	public function testThePortExtendsEveryRoleAndExportServiceImplementsIt(): void {
		foreach (array_keys(self::ROLES) as $role) {
			$this->assertContains($role, class_implements(ObjectExporterInterface::class));
			$this->assertContains($role, class_implements(ExportService::class));
		}
	}

	public function testEachRoleDeclaresOnlyItsOwnMethods(): void {
		foreach (self::ROLES as $role => $methods) {
			$names = array_map(
				static fn (\ReflectionMethod $method): string => $method->getName(),
				(new ReflectionClass($role))->getMethods()
			);
			sort($names);
			$this->assertSame($methods, $names, $role);
		}
	}

	public function testThePortStillOffersEveryExportMethodAndDeclaresSevenItself(): void {
		$port  = new ReflectionClass(ObjectExporterInterface::class);
		$own   = array_filter(
			$port->getMethods(),
			static fn (\ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === ObjectExporterInterface::class
		);
		$names = array_map(static fn (\ReflectionMethod $method): string => $method->getName(), $port->getMethods());

		$this->assertCount(10, $names);
		$this->assertCount(7, $own);
		foreach (self::ROLES as $methods) {
			foreach ($methods as $method) {
				$this->assertContains($method, $names);
			}
		}
	}

	public function testEveryRoleIsBoundToExportService(): void {
		foreach (array_keys(self::ROLES) as $role) {
			$this->assertSame(ExportService::class, ContractBindings::bindings()[$role] ?? null, $role);
		}
	}
}
