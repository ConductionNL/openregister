<?php

/**
 * The JSONLogic operators other apps contribute, checked and registered.
 *
 * JSONLogic keeps its operators in one global table, so a contributed name that
 * equals a core operator (`==`, `var`, `in`) or one of OpenRegister's own
 * ({@see FlowExpressionOperators}) would silently change what every existing
 * expression means. Such a name is refused and logged; the rest register.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use JWadhams\JsonLogic;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks other apps for operators and adds the acceptable ones to JSONLogic.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
class FlowExpressionContributions {

	/**
	 * The operators json-logic-php evaluates itself; a contribution may not take their names.
	 *
	 * @var array<int, string>
	 */
	public const CORE_OPERATORS = [
		'==', '===', '!=', '!==', '>', '>=', '<', '<=', '!', '!!', 'or', 'and', '?:', 'if', 'log', 'var',
		'missing', 'missing_some', 'in', 'cat', 'substr', 'max', 'min', '+', '-', '*', '/', '%',
		'map', 'filter', 'reduce', 'all', 'none', 'some', 'merge', 'method',
	];

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $events The dispatcher the contributing apps listen on.
	 * @param LoggerInterface  $logger Records refused contributions.
	 */
	public function __construct(
		private readonly IEventDispatcher $events,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Collect the contributions and add the acceptable ones to JSONLogic.
	 *
	 * Best effort: a listener that throws leaves expressions with the built-in
	 * operators, and an expression that uses a missing operator evaluates to
	 * null, which a condition reads as false.
	 *
	 * @param array<int, string> $builtIn The names OpenRegister registered itself.
	 *
	 * @return array<int, string> The names that were registered.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) json-logic-php only offers a static API.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public function register(array $builtIn): array {
		$registered = [];
		foreach ($this->accepted(builtIn: $builtIn) as $name => $operation) {
			JsonLogic::add_operation($name, $operation);
			$registered[] = $name;
		}

		return $registered;
	}//end register()

	/**
	 * The contributed operators whose names are well-formed and free.
	 *
	 * @param array<int, string> $builtIn The names OpenRegister registered itself.
	 *
	 * @return array<string, callable> Operator name => implementation.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public function accepted(array $builtIn): array {
		$taken    = array_merge(self::CORE_OPERATORS, $builtIn);
		$accepted = [];
		foreach ($this->contributed() as $name => $operation) {
			if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', (string)$name) !== 1 || in_array($name, $taken, true) === true) {
				$this->logger->warning(
					message: '[FlowExpressionContributions] Refused a contributed expression operator: its name is malformed or already taken.',
					context: ['file' => __FILE__, 'line' => __LINE__, 'operator' => (string)$name]
				);
				continue;
			}

			$accepted[(string)$name] = $operation;
		}

		return $accepted;
	}//end accepted()

	/**
	 * What the listening apps contribute; nothing when a listener fails.
	 *
	 * @return array<string, callable> Operator name => implementation.
	 */
	private function contributed(): array {
		$event = new RegisterFlowExpressionOperatorsEvent();
		try {
			$this->events->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowExpressionContributions] Could not collect contributed expression operators: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		return $event->getOperators();
	}//end contributed()
}//end class
