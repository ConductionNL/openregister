<?php

/**
 * A schema is refused at save when its `authorization.matrix` cannot be compiled.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixSaveCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DepartmentMatrixSaveCheck::class)]
final class DepartmentMatrixSaveCheckTest extends TestCase {

	/**
	 * A schema with the given properties and authorization.
	 *
	 * @param array<string, mixed>      $properties    The schema's properties.
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 *
	 * @return Schema
	 */
	private function schema(array $properties, ?array $authorization): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schema->setAuthorization($authorization);

		return $schema;
	}

	public function testASchemaWithoutAuthorizationPasses(): void {
		(new DepartmentMatrixSaveCheck())->check(schema: $this->schema(['department' => ['type' => 'string']], null));

		$this->addToAssertionCount(1);
	}

	public function testAnAuthorizationWithoutAMatrixPasses(): void {
		(new DepartmentMatrixSaveCheck())->check(schema: $this->schema([], ['read' => ['staff']]));

		$this->addToAssertionCount(1);
	}

	public function testAMatrixOnAFieldTheSchemaDoesNotDeclareIsRefused(): void {
		$matrix = ['field' => 'afdeling', 'userSource' => ['groups' => true], 'rows' => [['group' => 'team', 'value' => 'x']]];

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: The matrix field "afdeling" is not a property of this schema.');

		(new DepartmentMatrixSaveCheck())->check(schema: $this->schema(['department' => ['type' => 'string']], ['matrix' => $matrix]));
	}

	public function testAMatrixThatIsNotAnObjectIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: authorization.matrix must be an object.');

		(new DepartmentMatrixSaveCheck())->check(schema: $this->schema([], ['matrix' => 'staff']));
	}

	public function testAMatrixWithoutAFieldIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A matrix must name the object field it keys on.');

		(new DepartmentMatrixSaveCheck())->check(schema: $this->schema(['department' => ['type' => 'string']], ['matrix' => ['rows' => []]]));
	}
}
