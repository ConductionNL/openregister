<?php

/**
 * What is wrong with one row of a department/role matrix.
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
 * The findings for one matrix row: its group, its actions, its `until` and its `where`.
 *
 * Split from DepartmentMatrixValidator, which keeps the checks on the matrix
 * as a whole (its field, its user source, `rowsFrom`, `fileVerbs`) and asks
 * this class about each row. Every message names the row as the run names
 * it, so an administrator is sent to the one row that is wrong.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MatrixRowFindings {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $declaredActions The actions the schema declares itself, which a row may grant too.
	 */
	public function __construct(private readonly array $declaredActions = []) {
	}//end __construct()

	/**
	 * Findings for one row: its group and actions, then, for a row that is an object, its `until` and `where`.
	 *
	 * @param mixed        $row The declared row.
	 * @param MatrixRowRun $run The row's name in messages, the schema's properties and the matrix field.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the row reads.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function findings(mixed $row, MatrixRowRun $run): array {
		$findings = $this->rowFindings(row: $row, name: $run->name);
		if (is_array($row) === false) {
			return $findings;
		}

		return array_merge($findings, $this->whereFindings(row: $row, run: $run));
	}//end findings()

	/**
	 * Findings for ONE row.
	 *
	 * Every message names the row, because a matrix is a table an
	 * administrator typed and "a row is wrong" sends them back to read all of
	 * them.
	 *
	 * @param mixed  $row  The declared row.
	 * @param string $name The row's name in messages.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function rowFindings(mixed $row, string $name): array {
		if (is_array($row) === false) {
			return [self::rowFinding(code: 'matrix.bad-row', message: $name . ' is not an object.')];
		}

		$findings = [];
		if (trim((string)($row['group'] ?? '')) === '') {
			$findings[] = self::rowFinding(code: 'matrix.no-group', message: $name . ' names no role group.');
		}

		$actions = ($row['actions'] ?? null);
		if (is_array($actions) === false || count($actions) === 0) {
			$findings[] = self::rowFinding(code: 'matrix.no-actions', message: $name . ' grants no action.');
			return $findings;
		}

		return array_merge($findings, $this->actionFindings(actions: $actions, name: $name));
	}//end rowFindings()

	/**
	 * One finding about a row.
	 *
	 * @param string $code    The finding's code.
	 * @param string $message The sentence naming the row.
	 *
	 * @return array{code: string, message: string} The finding.
	 */
	private static function rowFinding(string $code, string $message): array {
		return [
			'code' => $code,
			'message' => $message,
		];
	}//end rowFinding()

	/**
	 * A finding for every action of a row this engine does not resolve.
	 *
	 * @param array  $actions The row's actions.
	 * @param string $name    The row's name in messages.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function actionFindings(array $actions, string $name): array {
		$findings = [];
		foreach ($actions as $action) {
			if (in_array(trim((string)$action), [...DepartmentMatrixCompiler::ACTIONS, ...$this->declaredActions], true) === false) {
				$findings[] = [
					'code' => 'matrix.unknown-action',
					'message' => $name . ' names the action "'
						. trim((string)$action) . '", which is not one this engine resolves.',
				];
			}
		}

		return $findings;
	}//end actionFindings()

	/**
	 * Findings for one row's `where` and `until`.
	 *
	 * The compiler drops a row it cannot read; refusing it here is what tells
	 * the administrator, before a row they wrote quietly grants nothing.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param MatrixRowRun         $run The row's name in messages, the schema's properties and the matrix field.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function whereFindings(array $row, MatrixRowRun $run): array {
		$name = $run->name;
		$findings = $this->untilFindings(row: $row, name: $name);

		$where = ($row['where'] ?? []);
		if ($this->isMalformedWhere(where: $where) === true) {
			$findings[] = ['code' => 'matrix.bad-where', 'message' => $name . ': where must be an object.'];
			return $findings;
		}

		$findings = array_merge(
			$findings,
			$this->whereEntryFindings(where: $where, run: $run)
		);

		return array_merge($findings, (new MatrixRowWhere())->crossingFindings(row: $row, name: $name));
	}//end whereFindings()

	/**
	 * The finding on an `until` that is not a date.
	 *
	 * @param array  $row  The row.
	 * @param string $name The row's name in messages.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function untilFindings(array $row, string $name): array {
		$until = ($row[GrantConstraints::UNTIL_KEY] ?? null);
		if ($until !== null && (is_string($until) === false || strtotime($until) === false)) {
			return [['code' => 'matrix.bad-until', 'message' => $name . ' has an end that is not a date.']];
		}

		return [];
	}//end untilFindings()

	/**
	 * Whether a `where` is not an object: not an array, or a non-empty list.
	 *
	 * @param mixed $where The declared `where`.
	 *
	 * @return bool True when it cannot be read as conditions.
	 */
	private function isMalformedWhere(mixed $where): bool {
		return is_array($where) === false || ($where !== [] && array_is_list($where) === true);
	}//end isMalformedWhere()

	/**
	 * One finding per `where` entry whose key or value is refused (key first).
	 *
	 * @param array        $where The conditions.
	 * @param MatrixRowRun $run   The row's name in messages, the schema's properties and the matrix field.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function whereEntryFindings(array $where, MatrixRowRun $run): array {
		$findings = [];
		foreach ($where as $key => $value) {
			$finding = (
				$this->whereKeyNameFinding(key: (string)$key, run: $run)
				?? $this->whereValueFinding(condition: $run->name . ': the condition on "' . (string)$key . '"', value: $value)
			);
			if ($finding !== null) {
				$findings[] = $finding;
			}
		}

		return $findings;
	}//end whereEntryFindings()

	/**
	 * The finding for the field one `where` condition names, or null when it reads.
	 *
	 * @param string       $key The property the condition is on.
	 * @param MatrixRowRun $run The row's name in messages, the schema's properties and the matrix field.
	 *
	 * @return array{code: string, message: string}|null The finding.
	 */
	private function whereKeyNameFinding(string $key, MatrixRowRun $run): ?array {
		$name = $run->name;
		if ($key === $run->shape->field) {
			return self::rowFinding(code: 'matrix.where-repeats-field', message: $name . ': where repeats the matrix field "' . $key . '".');
		}

		if (array_key_exists($key, $run->shape->properties) === false && in_array($key, DepartmentMatrixValidator::WHERE_METADATA_FIELDS, true) === false) {
			return self::rowFinding(
				code: 'matrix.where-unknown-field',
				message: $name . ': where names "' . $key . '", which is neither a property of this schema nor '
					. implode(' or ', DepartmentMatrixValidator::WHERE_METADATA_FIELDS) . '.'
			);
		}

		return null;
	}//end whereKeyNameFinding()

	/**
	 * The finding for the value of one `where` condition, or null when it reads.
	 *
	 * @param string $condition The condition as messages name it: the row and the property it is on.
	 * @param mixed  $value     The condition.
	 *
	 * @return array{code: string, message: string}|null The finding.
	 */
	private function whereValueFinding(string $condition, mixed $value): ?array {
		if ((new MatrixRowWhere())->condition(value: $value) === null) {
			return [
				'code' => 'matrix.bad-where-value',
				'message' => $condition . ' must be a value, a non-empty list of values or {$in: [...]}.',
			];
		}

		return null;
	}//end whereValueFinding()
}//end class
