<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of DepartmentMatrixDeclarationCheck: a schema without a matrix
 * passes, a matrix on a field the schema does not declare is refused with the
 * `authorization.matrix:` prefix, and AccessDeclarationChecks gives the same
 * answer through its delegate.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixDeclarationCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixDeclarationCheck
 * @covers \OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks
 */
final class DepartmentMatrixDeclarationCheckTest extends TestCase {

	private function schema(?array $authorization, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties($properties);
		$schema->setConfiguration([]);
		$schema->setAuthorization($authorization);
		return $schema;
	}//end schema()

	private function refusal(callable $call): ?string {
		try {
			$call();
		} catch (Exception $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	private function matrixOn(string $field): array {
		return ['read' => ['team'], 'matrix' => ['field' => $field, 'userSource' => ['groups' => true], 'rows' => [['group' => 'team', 'value' => 'x', 'actions' => ['read']]]]];
	}//end matrixOn()

	public function testASchemaWithoutAMatrixPasses(): void {
		$check = new DepartmentMatrixDeclarationCheck();
		$this->assertNull($this->refusal(fn () => $check->check($this->schema(null))));
		$this->assertNull($this->refusal(fn () => $check->check($this->schema(['read' => ['team']]))));
	}//end testASchemaWithoutAMatrixPasses()

	public function testAMatrixOnAnUndeclaredFieldIsRefused(): void {
		$message = $this->refusal(fn () => (new DepartmentMatrixDeclarationCheck())->check($this->schema($this->matrixOn('afdeling'))));
		$this->assertNotNull($message);
		$this->assertStringStartsWith('authorization.matrix: ', $message);
		$this->assertStringContainsString('afdeling', $message);
	}//end testAMatrixOnAnUndeclaredFieldIsRefused()

	public function testAMatrixOnADeclaredFieldPasses(): void {
		$schema = $this->schema($this->matrixOn('afdeling'), ['afdeling' => ['type' => 'string']]);
		$this->assertNull($this->refusal(fn () => (new DepartmentMatrixDeclarationCheck())->check($schema)));
	}//end testAMatrixOnADeclaredFieldPasses()

	public function testAccessDeclarationChecksDelegatesTheSameAnswer(): void {
		$schema = $this->schema($this->matrixOn('afdeling'));
		$direct = $this->refusal(fn () => (new DepartmentMatrixDeclarationCheck())->check($schema));
		$checks = new AccessDeclarationChecks($this->createMock(LoggerInterface::class));
		$this->assertSame($direct, $this->refusal(fn () => $checks->checkDepartmentMatrix($schema)));
	}//end testAccessDeclarationChecksDelegatesTheSameAnswer()
}//end class
