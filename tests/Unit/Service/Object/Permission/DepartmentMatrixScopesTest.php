<?php

/**
 * A department matrix compiles from the caller's groups, looked up only when a matrix is declared.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\Permission
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\Permission;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\Permission\DepartmentMatrixScopes;
use OCA\OpenRegister\Service\Object\Permission\PermissionDataServices;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see DepartmentMatrixScopes}.
 */
class DepartmentMatrixScopesTest extends TestCase {

	private function scopes(): DepartmentMatrixScopes {
		$data = new PermissionDataServices(
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			objectEntityMapper: $this->createMock(MagicMapperInterface::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		return new DepartmentMatrixScopes(data: $data, dispatcher: $this->createMock(IEventDispatcher::class));
	}

	private function schema(?array $authorization = null): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setSlug('zaak');
		$schema->setProperties(['department' => ['type' => 'string']]);
		$schema->setAuthorization($authorization);

		return $schema;
	}

	private function block(): array {
		return [
			'read' => ['admin'],
			DepartmentMatrixCompiler::KEY => [
				'field' => 'department',
				'userSource' => ['groupPrefix' => 'dept:'],
				'rows' => [['value' => '$self', 'group' => 'handlers', 'actions' => ['read', 'update']]],
			],
		];
	}

	public function testABlockWithoutAMatrixComesBackAsItIsWithoutLookingUpGroups(): void {
		$groupsOf = function (?string $userId): array {
			$this->fail('groups looked up without a matrix');
		};
		$caller = function (): ?string {
			$this->fail('caller resolved without a matrix');
		};

		$this->assertNull($this->scopes()->compile(authorization: null, schema: $this->schema(), caller: $caller, groupsOf: $groupsOf));
		$block = ['read' => ['admin']];
		$this->assertSame($block, $this->scopes()->compile(authorization: $block, schema: $this->schema(), caller: $caller, groupsOf: $groupsOf));
	}

	public function testAMatrixCompilesFromTheCallersGroups(): void {
		$compiled = $this->scopes()->compile(
			authorization: $this->block(),
			schema: $this->schema(),
			caller: fn (): ?string => 'anna',
			groupsOf: fn (?string $userId): array => ['anna' => ['dept:VTH', 'dept:BOR', 'other']][$userId] ?? []
		);
		unset($compiled[DepartmentMatrixCompiler::KEY]);

		$this->assertSame(
			[
				'read' => ['admin', ['group' => 'handlers', 'match' => ['department' => ['$in' => ['BOR', 'VTH']]]]],
				'update' => [['group' => 'handlers', 'match' => ['department' => ['$in' => ['BOR', 'VTH']]]]],
			],
			$compiled
		);
	}

	public function testAPreviewShowsTheUsersValuesAndNothingWithoutAMatrix(): void {
		$groupsOf = fn (?string $userId): array => ['dept:VTH'];

		$this->assertSame(['values' => [], 'scopes' => []], $this->scopes()->preview(schema: $this->schema(), userId: 'anna', groupsOf: $groupsOf));
		$preview = $this->scopes()->preview(schema: $this->schema(authorization: $this->block()), userId: 'anna', groupsOf: $groupsOf);
		$this->assertSame(['VTH'], $preview['values']);
	}
}//end class
