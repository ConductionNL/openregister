<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A schema whose `authorization.matrix` cannot be compiled is refused at save;
 * a schema without a matrix, or with a sound one, is left alone.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixSaveCheck;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DepartmentMatrixSaveCheck::class)]
#[UsesClass(DeclaredActions::class)]
#[UsesClass(DepartmentMatrixValidator::class)]
#[UsesClass(Schema::class)]
final class DepartmentMatrixSaveCheckTest extends TestCase {

	private const PROPERTIES = ['department' => ['type' => 'string']];

	private function schema(mixed $authorization, mixed $configuration=null): Schema {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$schema->setAuthorization($authorization);
		$schema->setConfiguration($configuration);

		return $schema;
	}

	/**
	 * A matrix over `department` with one row granting `$actions` to a group.
	 *
	 * @param array<int, string> $actions The row's actions.
	 * @param string             $field   The column the matrix reads.
	 *
	 * @return array<string, mixed>
	 */
	private function matrix(array $actions, string $field='department'): array {
		return [
			'matrix' => [
				'field'      => $field,
				'userSource' => ['groupPrefix' => 'dep-'],
				'rows'       => [['group' => 'staff', 'actions' => $actions, 'value' => 'x']],
			],
		];
	}

	public function testASchemaWithoutAuthorizationOrWithoutAMatrixIsLeftAlone(): void {
		$check = new DepartmentMatrixSaveCheck();

		$check->check($this->schema(null));
		$check->check($this->schema([]));
		$check->check($this->schema(['read' => ['staff']]));

		$this->addToAssertionCount(1);
	}

	public function testASoundMatrixIsAccepted(): void {
		(new DepartmentMatrixSaveCheck())->check($this->schema($this->matrix(['read', 'update'])));

		$this->addToAssertionCount(1);
	}

	public function testAMatrixOnAColumnTheSchemaDoesNotDeclareIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageMatches('/^authorization\.matrix: .*afdeling/');

		(new DepartmentMatrixSaveCheck())->check($this->schema($this->matrix(['read'], 'afdeling')));
	}

	public function testAMatrixWithSeveralFaultsNamesThemAllInOneMessage(): void {
		$broken = ['matrix' => ['field' => '', 'userSource' => 'x', 'rowsFrom' => '', 'fileVerbs' => 1]];

		try {
			(new DepartmentMatrixSaveCheck())->check($this->schema($broken));
			$this->fail('A matrix that cannot be compiled must be refused.');
		} catch (Exception $refused) {
			$this->assertStringStartsWith('authorization.matrix: ', $refused->getMessage());
			$findings = (new DepartmentMatrixValidator(declaredActions: []))->validate(self::PROPERTIES, $broken);
			$this->assertGreaterThan(1, count($findings));
			foreach ($findings as $finding) {
				$this->assertStringContainsString($finding['message'], $refused->getMessage());
			}
		}
	}

	public function testAnActionTheSchemaDoesNotDeclareIsRefusedAndADeclaredOneIsNot(): void {
		$check = new DepartmentMatrixSaveCheck();

		try {
			$check->check($this->schema($this->matrix(['escalate'])));
			$this->fail('An action the schema does not declare must be refused.');
		} catch (Exception $refused) {
			$this->assertStringContainsString('escalate', $refused->getMessage());
		}

		$declared = ['x-openregister-action' => ['escalate' => ['name' => 'Escalate', 'description' => 'Hand the case to a manager.']]];
		$check->check($this->schema($this->matrix(['escalate']), $declared));

		$this->addToAssertionCount(1);
	}

	public function testAMatrixThatIsNotAnObjectIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('authorization.matrix: authorization.matrix must be an object.');

		$schema = new Schema();
		$schema->setProperties([]);
		$schema->setAuthorization(['matrix' => 'staff']);

		(new DepartmentMatrixSaveCheck())->check($schema);
	}
}
