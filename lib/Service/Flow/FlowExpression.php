<?php

/**
 * Evaluates a flow's expressions against one item.
 *
 * Expressions are how one step reads another's output — the thing a condition
 * branches on, and the thing a field is set from. This uses JSONLogic
 * (`jwadhams/json-logic-php`), which openconnector already relies on for
 * synchronisation and endpoint conditions. One expression language for the
 * fleet, not two.
 *
 * WHY NOT A CODE NODE
 * -------------------
 * A JavaScript expression engine, which is what n8n uses, means running
 * user-authored code inside the Nextcloud process — full `OC\Server`, database
 * and filesystem access from a text field in a flow editor. That is not a
 * trade worth making, so JSONLogic is the ceiling here by decision, not by
 * omission. The route to the things it genuinely cannot express (loops with
 * state, parsing, crypto) is an optional sandboxed sidecar (#2066), never a
 * relaxation of this boundary.
 *
 * THE DATA IN SCOPE
 * -----------------
 * An expression sees a flat document, so `{"var": "json.status"}` reads the
 * current item's `status`:
 *
 *   json       the current item's record
 *   binary     the current item's attachments
 *   itemIndex  this item's position in the list
 *   itemCount  how many items the step received
 *   context    run-level metadata (run uuid, trigger, user)
 *   subject    the object the run is about
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-expressions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use JWadhams\JsonLogic;
use Throwable;

/**
 * JSONLogic evaluation with a flow-shaped data context.
 */
class FlowExpression {

	/**
	 * Whether the custom operators have been registered this request.
	 *
	 * @var boolean
	 */
	private static bool $operatorsRegistered = false;

	/**
	 * The operators other apps contribute; none until the app has booted.
	 *
	 * @var FlowExpressionContributions|null
	 */
	private static ?FlowExpressionContributions $contributions = null;

	/**
	 * Build the document an expression is evaluated against.
	 *
	 * `subject` is always present and empty here; a caller whose expressions
	 * read the object a run is about (a case sentry) fills it in.
	 *
	 * @param array                     $item    The current item.
	 * @param FlowExpressionDataOptions $options Its position, the list size and the run-level metadata.
	 *
	 * @return array<string, mixed> The data document.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md
	 */
	public function documentFor(array $item, FlowExpressionDataOptions $options): array {
		return [
			'json' => (array)($item[FlowItems::JSON] ?? []),
			'binary' => (array)($item[FlowItems::BINARY] ?? []),
			'itemIndex' => $options->itemIndex,
			'itemCount' => $options->itemCount,
			'context' => $options->context,
			'subject' => [],
		];
	}//end documentFor()

	/**
	 * Evaluate an expression.
	 *
	 * A malformed expression returns null rather than throwing. An author's
	 * typo should fail their condition, not abort a run mid-graph and leave
	 * side effects half applied — the failure belongs at save time, which is
	 * what {@see self::isValid()} is for.
	 *
	 * @param mixed $logic The JSONLogic expression.
	 * @param array $data The data document.
	 *
	 * @return mixed The result, or null when it could not be evaluated.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) json-logic-php only offers a static API.
	 */
	public function evaluate(mixed $logic, array $data) {
		self::registerOperators();

		try {
			return JsonLogic::apply($logic, $data);
		} catch (Throwable $e) {
			return null;
		}

	}//end evaluate()

	/**
	 * Evaluate an expression as a condition.
	 *
	 * JSONLogic returns a range of types; a condition needs exactly one bit.
	 * `apply()` returning null (an unevaluable expression) is FALSE, not true:
	 * a branch whose condition could not be evaluated must not be taken.
	 *
	 * @param mixed $logic The expression.
	 * @param array $data The data document.
	 *
	 * @return boolean Whether the condition holds.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md
	 */
	public function isTrue(mixed $logic, array $data): bool {
		$result = $this->evaluate(logic: $logic, data: $data);
		if ($result === null) {
			return false;
		}

		// JSONLogic's own truthiness: [] and '' and 0 are false.
		if (is_array($result) === true) {
			return $result !== [];
		}

		return (bool)$result;
	}//end isTrue()

	/**
	 * Whether an expression is well-formed enough to store.
	 *
	 * Called when a flow is saved, so a broken expression is caught in the
	 * editor instead of silently failing every run afterwards.
	 *
	 * @param mixed $logic The expression.
	 *
	 * @return boolean True when it evaluates against an empty document.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) json-logic-php only offers a static API.
	 */
	public function isValid(mixed $logic): bool {
		self::registerOperators();

		// Scalars are literals and always valid; only a rule object can be
		// malformed.
		if (is_array($logic) === false) {
			return true;
		}

		try {
			JsonLogic::apply($logic, $this->documentFor(item: [], options: new FlowExpressionDataOptions()));
			return true;
		} catch (Throwable $e) {
			return false;
		}

	}//end isValid()

	/**
	 * Add the operators flows need and JSONLogic does not ship, once per request.
	 *
	 * The operators themselves are {@see FlowExpressionOperators}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-expressions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowExpressionOperators is a stateless helper over its arguments; there is nothing to inject.
	 * json-logic-php only offers a static API.
	 */
	private static function registerOperators(): void {
		if (self::$operatorsRegistered === true) {
			return;
		}

		self::$operatorsRegistered = true;
		$builtIn = FlowExpressionOperators::all();
		foreach ($builtIn as $name => $operation) {
			JsonLogic::add_operation($name, $operation);
		}

		self::$contributions?->register(builtIn: array_keys($builtIn));
	}//end registerOperators()

	/**
	 * Install the source of the operators other apps contribute; called once at app boot.
	 *
	 * Static because this class is built with `new` in many places and the
	 * JSONLogic operator table it fills is global per request anyway. Nothing
	 * is asked of the other apps until an expression is first evaluated.
	 *
	 * @param FlowExpressionContributions $contributions The contributed operators.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public static function useContributions(FlowExpressionContributions $contributions): void {
		self::$contributions = $contributions;
	}//end useContributions()
}//end class
