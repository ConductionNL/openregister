<?php

/**
 * Tail tests for PermissionMatrixExporter: a grant that comes through the register's block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixRequest;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A schema without its own block is decided by the register's, and the row says so.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(PermissionMatrixExporter::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\PermissionMatrixRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\HoldersRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectPermissionsResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleOrigin::class)]
final class PermissionMatrixExporterTailTest extends TestCase {

	/**
	 * The register's grant is printed as the register default at register level.
	 *
	 * @return void
	 */
	public function testARegisterGrantIsPrintedAsTheRegisterDefault(): void {
		$catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$catalogue->method('verbs')->willReturn(['read', 'update']);
		$catalogue->method('isGrantable')->willReturn(true);
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('besluit');
		$schema->setAuthorization(null);
		$register = new Register();
		$register->setSlug('woo');
		$register->setSchemas([1]);
		$register->setAuthorization(['read' => ['redactie']]);

		$rows = iterator_to_array(
			(new PermissionMatrixExporter(catalogue: $catalogue))->rows(
				request: new PermissionMatrixRequest(registers: [$register], schemas: [$schema], subjects: [PermissionMatrixSubject::group('redactie')])
			),
			false
		);
		$cells = [];
		foreach ($rows as $row) {
			$cells[$row['action']] = [$row['granted'], $row['rule'], $row['level']];
		}

		$this->assertSame(['true', PermissionMatrixExporter::RULE_REGISTER, 'register'], $cells['read']);
		$this->assertSame(['false', 'none', ''], $cells['update']);
	}//end testARegisterGrantIsPrintedAsTheRegisterDefault()
}//end class
