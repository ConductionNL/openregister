<?php

/**
 * The role interfaces MigrationPackServiceInterface extends.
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

use OCA\OpenRegister\Service\MigrationPackService;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackBuiltinsInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackDocuments;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackImportInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackWriterInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MigrationPackServiceInterface port: every role is extended, every method is declared once.
 */
final class MigrationPackServiceRolesTest extends TestCase {

	private const ROLES = [
		MigrationPackReaderInterface::class,
		MigrationPackWriterInterface::class,
		MigrationPackBuiltinsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MigrationPackServiceInterface::class));
			$this->assertContains($role, class_implements(MigrationPackService::class));
		}

		$this->assertContains(MigrationPackServiceInterface::class, class_implements(MigrationPackService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(8, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(8, (new ReflectionClass(MigrationPackServiceInterface::class))->getMethods());
	}

	public function testPreviewAndImportAreTheDocumentsRoleNotTheService(): void {
		$this->assertContains(MigrationPackImportInterface::class, class_implements(MigrationPackDocuments::class));
		$this->assertNotContains(MigrationPackImportInterface::class, class_implements(MigrationPackService::class));
	}
}
