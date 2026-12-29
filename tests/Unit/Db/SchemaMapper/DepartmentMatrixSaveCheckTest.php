<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A schema save with a department matrix is refused when the matrix has
 * findings, naming every finding; a schema without one is never checked.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixSaveCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DepartmentMatrixSaveCheck::class)]
final class DepartmentMatrixSaveCheckTest extends TestCase {

	private const ROW = ['group' => 'staff', 'actions' => ['read'], 'value' => 'x'];

	/**
	 * A schema with a `department` property and the given authorization block.
	 *
	 * @param array<string, mixed>|null $authorization The block.
	 *
	 * @return Schema
	 */
	private function schema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setProperties(['department' => ['type' => 'string']]);
		$schema->setAuthorization($authorization);

		return $schema;
	}

	/**
	 * Authorization blocks the check lets through.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function blocksThatSave(): array {
		return [
			'no block'          => [null],
			'no matrix key'     => [['read' => ['staff']]],
			'a null matrix'     => [['matrix' => null]],
			'a valid matrix'    => [['matrix' => ['field' => 'department', 'userSource' => ['groupPrefix' => 'dep-'], 'rows' => [self::ROW]]]],
		];
	}

	#[DataProvider('blocksThatSave')]
	public function testASchemaWithoutMatrixFindingsSaves(?array $authorization): void {
		(new DepartmentMatrixSaveCheck())->check($this->schema($authorization));

		$this->addToAssertionCount(1);
	}

	public function testAMatrixThatIsNoObjectIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: authorization.matrix must be an object.');

		(new DepartmentMatrixSaveCheck())->check($this->schema(['matrix' => 'department']));
	}

	public function testEveryFindingIsNamedInTheRefusal(): void {
		$matrix = ['field' => 'afdeling', 'userSource' => ['groupPrefix' => 'dep-']];

		try {
			(new DepartmentMatrixSaveCheck())->check($this->schema(['matrix' => $matrix]));
			$this->fail('A matrix with findings saved.');
		} catch (Exception $e) {
			$this->assertStringStartsWith('authorization.matrix: ', $e->getMessage());
			$this->assertStringContainsString('The matrix field "afdeling" is not a property of this schema.', $e->getMessage());
			$this->assertStringContainsString(' A matrix must declare at least one row.', $e->getMessage());
		}
	}
}
