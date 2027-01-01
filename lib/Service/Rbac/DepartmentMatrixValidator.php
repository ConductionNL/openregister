<?php

/**
 * What is wrong with a department/role matrix, before it can grant anything.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Refuses a matrix that cannot be compiled, naming the row that is wrong.
 *
 * WHY THIS IS NOT IN THE COMPILER. The two run at different moments and one
 * of them must not be skippable: the checks here happen when a SCHEMA IS
 * SAVED, and the compile happens on every read afterwards. A matrix on
 * `afdeling` where the schema declares `department` compiles to a condition
 * on a column that does not exist, and the SQL path answers that by dropping
 * the predicate — the widening direction, arriving in silence. The save is
 * the last point at which it can be named.
 *
 * Every message names the row by index, because a matrix is a table an
 * administrator typed and "a row is wrong" sends them back to read all of
 * them.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class DepartmentMatrixValidator {

	/**
	 * The matrix key naming the provider of rows an app adds at check time.
	 *
	 * @var string
	 */
	public const ROWS_FROM_KEY = 'rowsFrom';

	/**
	 * Metadata fields a row's `where` may name besides the schema's properties.
	 *
	 * Each is a column of every magic table that the system sets (a writer
	 * cannot put it in the object body) and that every enforcement path reads
	 * the same way: `t._organisation` on the list, `@self.organisation` on a
	 * single object.
	 *
	 * @var string[]
	 */
	public const WHERE_METADATA_FIELDS = ['_organisation', '_owner'];

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $declaredActions The actions the schema declares itself, which a row may grant too.
	 */
	public function __construct(private readonly array $declaredActions = []) {
	}//end __construct()

	/**
	 * This validator for a schema that declares these actions.
	 *
	 * @param array<int, string> $declaredActions The schema's declared action keys.
	 *
	 * @return self The validator.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	public function withDeclaredActions(array $declaredActions): self {
		return new self(declaredActions: $declaredActions);
	}//end withDeclaredActions()

	/**
	 * Findings for one row, as the compiler will read it.
	 *
	 * Used for rows an app adds at check time, which never pass a schema save.
	 *
	 * @param mixed       $row   The row.
	 * @param MatrixShape $shape The schema's properties and the matrix field.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the row reads.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function findingsForRow(mixed $row, MatrixShape $shape): array {
		return $this->rowChecks()->findings(row: $row, run: self::runOf(index: 0, shape: $shape));
	}//end findingsForRow()

	/**
	 * Findings for a matrix declared on a schema.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param array<string, mixed>|null $authorization The authorization block.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when valid.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function validate(array $properties, ?array $authorization): array {
		$matrix = ($authorization[DepartmentMatrixCompiler::KEY] ?? null);
		if ($matrix === null) {
			return [];
		}

		if (is_array($matrix) === false) {
			return [['code' => 'matrix.not-object', 'message' => 'authorization.matrix must be an object.']];
		}

		return $this->matrixFindings(matrix: $matrix, properties: $properties);
	}//end validate()

	/**
	 * The findings of a declared matrix object: its field, its user source, then its rows.
	 *
	 * @param array<string, mixed> $matrix     The matrix.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function matrixFindings(array $matrix, array $properties): array {
		$field = trim((string)($matrix['field'] ?? ''));
		$findings = $this->fieldFindings(field: $field, properties: $properties);

		$findings = array_merge($findings, $this->validateUserSource(source: ($matrix['userSource'] ?? null)));

		return array_merge(
			$findings,
			$this->rowsFindings(matrix: $matrix, shape: new MatrixShape(properties: $properties, field: $field))
		);
	}//end matrixFindings()

	/**
	 * One finding.
	 *
	 * @param string $code    The finding's code.
	 * @param string $message The finding in plain words.
	 *
	 * @return array{code: string, message: string} The finding.
	 */
	private static function finding(string $code, string $message): array {
		return ['code' => $code, 'message' => $message];
	}//end finding()

	/**
	 * The findings on the field a matrix keys on.
	 *
	 * @param string $field      The trimmed field name.
	 * @param array  $properties The schema's properties.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function fieldFindings(string $field, array $properties): array {
		if ($field === '') {
			return [['code' => 'matrix.no-field', 'message' => 'A matrix must name the object field it keys on.']];
		}

		if (array_key_exists($field, $properties) === false) {
			// Named rather than described: a matrix on `afdeling` where the
			// schema declares `department` compiles to a condition on a column
			// that does not exist, which the SQL path answers by dropping the
			// predicate.
			return [
				[
					'code' => 'matrix.unknown-field',
					'message' => 'The matrix field "' . $field . '" is not a property of this schema.',
				],
			];
		}

		return [];
	}//end fieldFindings()

	/**
	 * Findings for `rowsFrom` and the declared rows.
	 *
	 * A matrix that names a provider may declare no rows of its own: its rows
	 * arrive at check time.
	 *
	 * @param array<string, mixed> $matrix The matrix.
	 * @param MatrixShape          $shape  The schema's properties and the matrix field.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function rowsFindings(array $matrix, MatrixShape $shape): array {
		$rowsFrom = ($matrix[self::ROWS_FROM_KEY] ?? null);
		$findings = array_merge($this->rowsFromFindings(rowsFrom: $rowsFrom), $this->fileVerbsFindings(matrix: $matrix));

		$rows = ($matrix['rows'] ?? null);
		if ($this->providerSuppliesRows(rowsFrom: $rowsFrom, rows: $rows) === true) {
			return $findings;
		}

		return array_merge(
			$findings,
			$this->validateRows(rows: $rows, shape: $shape)
		);
	}//end rowsFindings()

	/**
	 * The finding on a `rowsFrom` that names no provider.
	 *
	 * @param mixed $rowsFrom The declared provider, or null.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function rowsFromFindings(mixed $rowsFrom): array {
		if ($rowsFrom !== null && (is_string($rowsFrom) === false || trim($rowsFrom) === '')) {
			return [['code' => 'matrix.bad-rows-from', 'message' => 'rowsFrom must name a provider.']];
		}

		return [];
	}//end rowsFromFindings()

	/**
	 * The finding on a `fileVerbs` that is not a boolean.
	 *
	 * @param array $matrix The matrix declaration.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function fileVerbsFindings(array $matrix): array {
		if (array_key_exists('fileVerbs', $matrix) === true && is_bool($matrix['fileVerbs']) === false) {
			return [['code' => 'matrix.bad-file-verbs', 'message' => 'fileVerbs must be true or false.']];
		}

		return [];
	}//end fileVerbsFindings()

	/**
	 * Whether a provider stands in for rows the declaration leaves out.
	 *
	 * @param mixed $rowsFrom The declared provider, or null.
	 * @param mixed $rows     The declared rows.
	 *
	 * @return bool True when the rows are not the declaration's to check.
	 */
	private function providerSuppliesRows(mixed $rowsFrom, mixed $rows): bool {
		return $rowsFrom !== null && ($rows === null || $rows === []);
	}//end providerSuppliesRows()

	/**
	 * Findings for the user source.
	 *
	 * @param mixed $source The declared source.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateUserSource(mixed $source): array {
		if (is_array($source) === false) {
			return [self::finding(code: 'matrix.no-user-source', message: 'A matrix must declare where a user\'s own values come from.')];
		}

		if ($this->declaresAUserSource(source: $source) === false) {
			return [
				self::finding(
					code: 'matrix.bad-user-source',
					message: 'userSource must declare groups: true, a groupPrefix, or a schema and property pair.'
				),
			];
		}

		return [];
	}//end validateUserSource()

	/**
	 * Whether a userSource declares groups: true, a groupPrefix, or a schema and property pair.
	 *
	 * @param array $source The userSource declaration.
	 *
	 * @return bool True when at least one form is declared.
	 */
	private function declaresAUserSource(array $source): bool {
		$hasGroups = (($source['groups'] ?? false) === true);
		$hasPrefix = (trim((string)($source['groupPrefix'] ?? '')) !== '');

		return $hasGroups === true || $hasPrefix === true || $this->declaresASchemaSource(source: $source);
	}//end declaresAUserSource()

	/**
	 * Whether a userSource names both a schema and a property.
	 *
	 * @param array $source The userSource declaration.
	 *
	 * @return bool True when both are non-blank.
	 */
	private function declaresASchemaSource(array $source): bool {
		return (trim((string)($source['schema'] ?? '')) !== ''
			&& trim((string)($source['property'] ?? '')) !== '');
	}//end declaresASchemaSource()

	/**
	 * Findings for the rows.
	 *
	 * @param mixed       $rows  The declared rows.
	 * @param MatrixShape $shape The schema's properties, which a `where` key must name, and the matrix field, which a `where` may not repeat.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateRows(mixed $rows, MatrixShape $shape): array {
		if (is_array($rows) === false || count($rows) === 0) {
			return [['code' => 'matrix.no-rows', 'message' => 'A matrix must declare at least one row.']];
		}

		$checks   = $this->rowChecks();
		$findings = [];
		foreach ($rows as $index => $row) {
			$findings = array_merge($findings, $checks->findings(row: $row, run: self::runOf(index: $index, shape: $shape)));
		}

		return $findings;
	}//end validateRows()

	/**
	 * The checks on one row, with the actions this schema declares.
	 *
	 * @return MatrixRowFindings The row checks.
	 */
	private function rowChecks(): MatrixRowFindings {
		return new MatrixRowFindings(declaredActions: $this->declaredActions);
	}//end rowChecks()

	/**
	 * The run of one row: its name in messages and the matrix shape.
	 *
	 * @param int|string  $index The row's index.
	 * @param MatrixShape $shape The schema's properties and the matrix field.
	 *
	 * @return MatrixRowRun The run.
	 */
	private static function runOf(int|string $index, MatrixShape $shape): MatrixRowRun {
		return new MatrixRowRun(name: 'Row ' . (string)$index, shape: $shape);
	}//end runOf()

}//end class
