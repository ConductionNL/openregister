<?php

/**
 * Parses a scheduled-trigger `filter` annotation into a normalised AST.
 *
 * This is the single gate between what an author writes and what the engine
 * runs. The validator reports the errors this parser produces; the evaluator
 * executes the AST it produces. Neither enumerates operators itself, so a shape
 * the validator accepts is by construction a shape the evaluator can execute —
 * which is precisely what was untrue before: 24 filter entries across three
 * apps were accepted at save time and matched nothing at scan time.
 *
 * The AST is deliberately free of anything time-dependent. A clause holds its
 * operand exactly as written and the evaluator resolves `now` against the scan's
 * single reference instant, so parsing can be cached and, later, compiled to SQL
 * (PERF-3) without the parse result silently ageing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateInterval;
use Exception;

/**
 * Turns a raw `filter` map into either an AST or a list of structured errors.
 *
 * The class is complex because the grammar is: four entry forms, eight
 * operators over four operand families, and two nesting combinators. Splitting
 * it further would separate the accept decision from the error that explains a
 * rejection, and it is exactly that separation — the validator deciding one
 * thing and the evaluator another — which let 24 unexecutable filters ship.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.StaticAccess)
 */
final class ScheduledFilterParser {

	/**
	 * Parse a filter map.
	 *
	 * @param array<string, mixed> $filter  The raw `trigger.filter` map.
	 * @param string               $ruleKey Notification rule name, for error reporting.
	 *
	 * @return array{ast: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *         `ast` is null when `errors` is non-empty.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function parse(array $filter, string $ruleKey = ''): array {
		$results = [];
		foreach ($filter as $key => $spec) {
			$position  = new ScheduledFilterPosition(ruleKey: $ruleKey, path: (string) $key, depth: 1, key: (string) $key);
			$results[] = $this->parseTopLevelEntry(spec: $spec, position: $position);
		}

		$merged = $this->mergeResults(results: $results);
		if (empty($merged['errors']) === false) {
			return ['ast' => null, 'errors' => $merged['errors']];
		}

		// Top-level entries are ANDed, unchanged from the previous grammar.
		return [
			'ast'    => ['type' => 'all', 'clauses' => $merged['nodes']],
			'errors' => [],
		];

	}//end parse()

	/**
	 * Merge single-node parse results into one list of nodes and one list of errors.
	 *
	 * @param array<int, array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}> $results Parse results, in order.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function mergeResults(array $results): array {
		$errors = [];
		$nodes  = [];
		foreach ($results as $parsed) {
			$errors = array_merge($errors, $parsed['errors']);
			if ($parsed['node'] !== null) {
				$nodes[] = $parsed['node'];
			}
		}

		return ['nodes' => $nodes, 'errors' => $errors];

	}//end mergeResults()

	/**
	 * Parse one top-level entry: a combinator or a field.
	 *
	 * @param mixed                   $spec     The entry's value.
	 * @param ScheduledFilterPosition $position The entry, keyed by its field or combinator.
	 *
	 * @return array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseTopLevelEntry($spec, ScheduledFilterPosition $position): array {
		if (ScheduledFilterGrammar::isCombinator($position->key) === true) {
			return $this->parseCombinator(spec: $spec, position: $position);
		}

		return $this->parseFieldEntry(spec: $spec, position: $position);

	}//end parseTopLevelEntry()

	/**
	 * Parse one top-level `field => spec` entry into a leaf node.
	 *
	 * @param mixed                   $spec     Scalar, bare list, or operator object.
	 * @param ScheduledFilterPosition $position The entry, keyed by its field.
	 *
	 * @return array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseFieldEntry($spec, ScheduledFilterPosition $position): array {
		// Scalar shortcut — strict equality, the historical default.
		if (is_array($spec) === false) {
			return $this->accept(node: ['type' => 'leaf', 'field' => $position->key, 'operator' => 'equals', 'operand' => $spec]);
		}

		// Operator object.
		if (array_is_list($spec) === false) {
			return $this->parseOperatorObject(spec: $spec, position: $position);
		}

		// Bare list — membership over the list.
		if ($spec === []) {
			return $this->reject(error: $this->emptyListError(position: $position));
		}

		return $this->accept(node: ['type' => 'leaf', 'field' => $position->key, 'operator' => 'in', 'operand' => $spec]);

	}//end parseFieldEntry()

	/**
	 * The error for a bare empty list, which can never match.
	 *
	 * @param ScheduledFilterPosition $position The entry, keyed by its field.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function emptyListError(ScheduledFilterPosition $position): array {
		return $position->error(
			code: 'notification-scheduled-empty-list',
			issue: [
				'field'   => $position->path,
				'value'   => [],
				'message' => $position->message(diagnosis: ' is an empty list; a membership test over no values can never match.'),
			]
		);

	}//end emptyListError()

	/**
	 * Parse an operator object into a leaf node.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry, keyed by the field it tests.
	 *
	 * @return array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseOperatorObject(array $spec, ScheduledFilterPosition $position): array {
		$errors = $this->operatorErrors(spec: $spec, position: $position);
		if (empty($errors) === true) {
			$errors = $this->validateOperand(spec: $spec, position: $position);
		}

		if (empty($errors) === false) {
			return ['node' => null, 'errors' => $errors];
		}

		return $this->accept(node: $this->operatorLeaf(spec: $spec, position: $position));

	}//end parseOperatorObject()

	/**
	 * The leaf node of a valid operator object.
	 *
	 * @param array<string, mixed>    $spec     The operator object, already validated.
	 * @param ScheduledFilterPosition $position The clause, keyed by its field.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function operatorLeaf(array $spec, ScheduledFilterPosition $position): array {
		$operator = (string) $spec['operator'];

		return [
			'type'     => 'leaf',
			'field'    => $position->key,
			'operator' => $operator,
			'operand'  => $spec[ScheduledFilterGrammar::operandKey($operator)],
		];

	}//end operatorLeaf()

	/**
	 * Check an operator object names a known operator and carries its operand key.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operator and its key are present.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function operatorErrors(array $spec, ScheduledFilterPosition $position): array {
		if (array_key_exists('operator', $spec) === false) {
			return [$this->missingOperatorError(spec: $spec, position: $position)];
		}

		$operator = (string) $spec['operator'];
		if (ScheduledFilterGrammar::isOperator($operator) === false) {
			return [$this->unknownOperatorError(operator: $operator, position: $position)];
		}

		if (array_key_exists(ScheduledFilterGrammar::operandKey($operator), $spec) === true) {
			return [];
		}

		return [$this->missingOperandError(operator: $operator, position: $position)];

	}//end operatorErrors()

	/**
	 * The error for an operator object whose `operator` is not a known operator.
	 *
	 * @param string                  $operator The operator as written.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function unknownOperatorError(string $operator, ScheduledFilterPosition $position): array {
		$allowed = implode(', ', ScheduledFilterGrammar::OPERATORS);

		return $position->failure(
			code: 'notification-scheduled-bad-filter-operator',
			finding: [
				'suffix'    => '.operator',
				'value'     => $operator,
				'diagnosis' => sprintf('.operator must be one of [%s]; got "%s".', $allowed, $operator),
			]
		);

	}//end unknownOperatorError()

	/**
	 * The error for an operator object without the operand key its operator requires.
	 *
	 * @param string                  $operator The known operator.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function missingOperandError(string $operator, ScheduledFilterPosition $position): array {
		$operandKey = ScheduledFilterGrammar::operandKey($operator);

		return $position->failure(
			code: 'notification-scheduled-bad-filter-missing-value',
			finding: [
				'suffix'    => '.'.$operandKey,
				'value'     => null,
				'diagnosis' => sprintf(' uses operator "%s" and therefore requires a "%s" key.', $operator, $operandKey),
			]
		);

	}//end missingOperandError()

	/**
	 * The error for an operator object without an `operator` key.
	 *
	 * `op` is the spelling openconnector reached for. It gets its own error
	 * naming the expected key, because the author's intent is unambiguous and
	 * the fix is one word.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function missingOperatorError(array $spec, ScheduledFilterPosition $position): array {
		if (array_key_exists('op', $spec) === true) {
			return $this->misnamedOperatorError(operator: $spec['op'], position: $position);
		}

		return $position->failure(
			code: 'notification-scheduled-bad-filter-shape',
			finding: [
				'value'     => $spec,
				'diagnosis' => ' is a map without an "operator" key; it is neither a scalar, a list, nor an operator object.',
			]
		);

	}//end missingOperatorError()

	/**
	 * The error for an operator written under "op" instead of "operator".
	 *
	 * @param mixed                   $operator The value found under "op".
	 * @param ScheduledFilterPosition $position The offending entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function misnamedOperatorError($operator, ScheduledFilterPosition $position): array {
		return $position->failure(
			code: 'notification-scheduled-bad-filter-operator-key',
			finding: [
				'value'     => $operator,
				'diagnosis' => sprintf(
					' names the operator under "op"; the expected key is "operator" (got "op": %s).',
					var_export($operator, true)
				),
			]
		);

	}//end misnamedOperatorError()

	/**
	 * Check that an operand suits its operator.
	 *
	 * @param array<string, mixed>    $spec     The operator object, with a known operator and its operand key.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateOperand(array $spec, ScheduledFilterPosition $position): array {
		$operator = (string) $spec['operator'];

		if (in_array($operator, ScheduledFilterGrammar::MEMBERSHIP_OPERATORS, true) === true) {
			return $this->validateMembershipOperand(spec: $spec, position: $position);
		}

		if (in_array($operator, ScheduledFilterGrammar::DURATION_OPERATORS, true) === true) {
			return $this->validateDurationOperand(spec: $spec, position: $position);
		}

		if (in_array($operator, ScheduledFilterGrammar::INSTANT_OPERATORS, true) === true) {
			return $this->validateInstantOperand(spec: $spec, position: $position);
		}

		return $this->validateScalarOperand(spec: $spec, position: $position);

	}//end validateOperand()

	/**
	 * Check a membership operand is a non-empty list.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateMembershipOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['values'];
		if (is_array($operand) === true && array_is_list($operand) === true && $operand !== []) {
			return [];
		}

		$diagnosis = ' uses operator "%s" and therefore requires "values" to be a non-empty list.';
		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-values',
				finding: ['suffix' => '.values', 'value' => $operand, 'diagnosis' => sprintf($diagnosis, (string) $spec['operator'])]
			),
		];

	}//end validateMembershipOperand()

	/**
	 * Check a duration operand parses as an ISO-8601 duration.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateDurationOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['value'];
		if (is_string($operand) === true && $this->parseDuration(duration: (string) $operand) !== null) {
			return [];
		}

		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-duration',
				finding: $this->operandFinding(spec: $spec, requires: 'an ISO-8601 duration (e.g. "P7D", "PT24H")')
			),
		];

	}//end validateDurationOperand()

	/**
	 * Check an instant operand resolves.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateInstantOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['value'];
		if (is_string($operand) === true && $this->isResolvableInstant(value: (string) $operand) === true) {
			return [];
		}

		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-instant',
				finding: $this->operandFinding(
					spec: $spec,
					requires: '"now", an ISO-8601 date/date-time, or a signed ISO-8601 duration ("P7D" future, "-P7D" past)'
				)
			),
		];

	}//end validateInstantOperand()

	/**
	 * The finding for an operand its operator cannot use: the operand, and what the operator requires instead.
	 *
	 * @param array<string, mixed> $spec     The operator object.
	 * @param string               $requires What the operator requires, as the diagnosis names it.
	 *
	 * @return array{suffix: string, value: mixed, diagnosis: string} The finding.
	 */
	private function operandFinding(array $spec, string $requires): array {
		$diagnosis = sprintf(
			' uses operator "%s" and therefore requires %s; got %s.',
			(string) $spec['operator'],
			$requires,
			var_export($spec['value'], true)
		);
		return ['suffix' => '.value', 'value' => $spec['value'], 'diagnosis' => $diagnosis];

	}//end operandFinding()

	/**
	 * Check a scalar operand is not an array.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateScalarOperand(array $spec, ScheduledFilterPosition $position): array {
		$operator   = (string) $spec['operator'];
		$operandKey = ScheduledFilterGrammar::operandKey($operator);
		$operand    = $spec[$operandKey];
		if (is_array($operand) === false) {
			return [];
		}

		$diagnosis = sprintf(' uses operator "%s" and therefore requires a scalar "value"; got an array.', $operator);
		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-value',
				finding: ['suffix' => '.'.$operandKey, 'value' => $operand, 'diagnosis' => $diagnosis]
			),
		];

	}//end validateScalarOperand()

	/**
	 * Parse a combinator entry into a nested node.
	 *
	 * @param mixed                   $spec     The clause list.
	 * @param ScheduledFilterPosition $position The entry, keyed by its combinator (`all` or `any`).
	 *
	 * @return array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseCombinator($spec, ScheduledFilterPosition $position): array {
		if ($position->depth > ScheduledFilterGrammar::MAX_DEPTH) {
			return $this->reject(error: $this->tooDeepError(position: $position));
		}

		if (is_array($spec) === false || array_is_list($spec) === false) {
			return $this->reject(
				error: $position->failure(
					code: 'notification-scheduled-bad-combinator',
					finding: ['value' => $spec, 'diagnosis' => ' must be a list of clauses.']
				)
			);
		}

		return $this->parseClauseList(spec: $spec, position: $position);

	}//end parseCombinator()

	/**
	 * The error for a combinator nested deeper than the grammar allows.
	 *
	 * @param ScheduledFilterPosition $position The combinator entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function tooDeepError(ScheduledFilterPosition $position): array {
		return $position->error(
			code: 'notification-scheduled-filter-too-deep',
			issue: [
				'field'   => $position->field(),
				'value'   => $position->depth,
				'message' => $position->message(
					diagnosis: sprintf(' nests combinators deeper than %d levels.', ScheduledFilterGrammar::MAX_DEPTH)
				),
			]
		);

	}//end tooDeepError()

	/**
	 * Parse a combinator's clause list into one node, or every clause error.
	 *
	 * @param array<int, mixed>       $spec     The clause list.
	 * @param ScheduledFilterPosition $position The entry, keyed by its combinator (`all` or `any`).
	 *
	 * @return array{node: ?array<string, mixed>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseClauseList(array $spec, ScheduledFilterPosition $position): array {
		$errors  = [];
		$clauses = [];

		foreach ($spec as $index => $clause) {
			$parsed = $this->parseClause(clause: $clause, position: $position->clause(index: (int) $index));

			$errors  = array_merge($errors, $parsed['errors']);
			$clauses = array_merge($clauses, $parsed['nodes']);
		}

		if (empty($errors) === false) {
			return ['node' => null, 'errors' => $errors];
		}

		return $this->accept(node: ['type' => $position->key, 'clauses' => $clauses]);

	}//end parseClauseList()

	/**
	 * Parse one clause inside a combinator.
	 *
	 * A clause is either a nested combinator or a `{field, operator, …}` object.
	 *
	 * @param mixed                   $clause   The clause as written.
	 * @param ScheduledFilterPosition $position The clause, at the depth of its combinator.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseClause($clause, ScheduledFilterPosition $position): array {
		if (is_array($clause) === false) {
			return $this->clauseFailure(
				error: $position->failure(code: 'notification-scheduled-bad-clause', finding: ['value' => $clause, 'diagnosis' => ' must be a clause object.'])
			);
		}

		// A clause may itself be a nested combinator.
		$nestedKeys = array_intersect(array_keys($clause), ScheduledFilterGrammar::COMBINATORS);
		if (empty($nestedKeys) === false) {
			return $this->parseNestedCombinators(clause: $clause, position: $position);
		}

		return $this->parseFieldClause(clause: $clause, position: $position);

	}//end parseClause()

	/**
	 * Parse a `{field, operator, …}` clause, refusing one without a string `field`.
	 *
	 * @param array<string, mixed>    $clause   The clause, not a nested combinator.
	 * @param ScheduledFilterPosition $position The clause, at the depth of its combinator.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseFieldClause(array $clause, ScheduledFilterPosition $position): array {
		if (array_key_exists('field', $clause) === false || is_string($clause['field']) === false) {
			$finding = ['suffix' => '.field', 'value' => ($clause['field'] ?? null), 'diagnosis' => ' requires a string "field".'];
			return $this->clauseFailure(error: $position->failure(code: 'notification-scheduled-bad-clause-field', finding: $finding));
		}

		$parsed = $this->parseOperatorObject(spec: $clause, position: $position->testing(field: (string) $clause['field']));

		return $this->mergeResults(results: [$parsed]);

	}//end parseFieldClause()

	/**
	 * The result of a clause that failed with one error.
	 *
	 * @param array<string, mixed> $error The clause's error.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function clauseFailure(array $error): array {
		return [
			'nodes'  => [],
			'errors' => [$error],
		];

	}//end clauseFailure()

	/**
	 * Parse every combinator a clause names, one level deeper.
	 *
	 * @param array<string, mixed>    $clause   The clause, holding `all` and/or `any`.
	 * @param ScheduledFilterPosition $position The clause.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function parseNestedCombinators(array $clause, ScheduledFilterPosition $position): array {
		$results = [];
		foreach (array_intersect(array_keys($clause), ScheduledFilterGrammar::COMBINATORS) as $nestedKey) {
			$results[] = $this->parseCombinator(
				spec: $clause[$nestedKey],
				position: $position->nested(combinator: (string) $nestedKey)
			);
		}

		return $this->mergeResults(results: $results);

	}//end parseNestedCombinators()

	/**
	 * Report whether a reference instant can be resolved.
	 *
	 * @param string $value The instant as written.
	 *
	 * @return bool True when `now`, a parseable date, or a signed duration.
	 */
	private function isResolvableInstant(string $value): bool {
		if ($value === ScheduledFilterGrammar::INSTANT_NOW) {
			return true;
		}

		if ($this->parseDuration(duration: $value) !== null) {
			return true;
		}

		return (strtotime($value) !== false);

	}//end isResolvableInstant()

	/**
	 * Parse an ISO-8601 duration, accepting a leading `-` for the past direction.
	 *
	 * `DateInterval::__construct()` rejects a leading minus, so the sign is
	 * stripped and expressed as `invert`.
	 *
	 * @param string $duration The duration as written.
	 *
	 * @return DateInterval|null The interval, or null when unparseable.
	 */
	private function parseDuration(string $duration): ?DateInterval {
		if ($duration === '') {
			return null;
		}

		$negative = str_starts_with($duration, '-');
		$interval = $this->dateInterval(spec: substr($duration, (int) $negative));
		if ($interval !== null && $negative === true) {
			$interval->invert = 1;
		}

		return $interval;

	}//end parseDuration()

	/**
	 * An unsigned ISO-8601 duration, or null when it does not parse.
	 *
	 * @param string $spec The duration without a sign.
	 *
	 * @return DateInterval|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function dateInterval(string $spec): ?DateInterval {
		try {
			return new DateInterval($spec);
		} catch (Exception $e) {
			return null;
		}

	}//end dateInterval()

	/**
	 * Wrap a parsed node as a successful result.
	 *
	 * @param array<string, mixed> $node The parsed node.
	 *
	 * @return array{node: array<string, mixed>, errors: array<int, array<string, mixed>>}
	 */
	private function accept(array $node): array {
		return ['node' => $node, 'errors' => []];

	}//end accept()

	/**
	 * Wrap one error as a failed result.
	 *
	 * @param array<string, mixed> $error The error entry.
	 *
	 * @return array{node: null, errors: array<int, array<string, mixed>>}
	 */
	private function reject(array $error): array {
		return ['node' => null, 'errors' => [$error]];

	}//end reject()

}//end class
