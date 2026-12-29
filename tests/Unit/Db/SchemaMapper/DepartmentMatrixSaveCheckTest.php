<?php

/**
 * The schema save check: a department matrix is validated before the schema is stored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixSaveCheck;
use PHPUnit\Framework\TestCase;

class DepartmentMatrixSaveCheckTest extends TestCase {

	private function schema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);
		$schema->setProperties([]);

		return $schema;
	}

	public function testASchemaWithoutAuthorizationOrMatrixPasses(): void {
		$check = new DepartmentMatrixSaveCheck();

		$check->check($this->schema(null));
		$check->check($this->schema(['read' => ['staff']]));

		$this->addToAssertionCount(1);
	}

	public function testAMatrixThatIsNotAnObjectIsRefusedWithTheFinding(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: authorization.matrix must be an object.');

		(new DepartmentMatrixSaveCheck())->check($this->schema(['matrix' => 'oops']));
	}

	public function testAMatrixWithoutAKeyFieldIsRefusedWithTheFinding(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: A matrix must name the object field it keys on.');

		(new DepartmentMatrixSaveCheck())->check($this->schema(['matrix' => ['rows' => []]]));
	}
}
