<?php

/**
 * The parser's place in the tokens of a metric expression.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Walks the tokens of a metric expression: looks at the next one and takes it when it is what the grammar expects.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricCursor {

	/**
	 * The parser's position in the tokens.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * A cursor at the first token.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens, as ReportMetricTokens gives them.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function __construct(private readonly array $tokens) {
	}//end __construct()

	/**
	 * The next token, or null at the end.
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function peek(): ?array {
		return ($this->tokens[$this->position] ?? null);
	}//end peek()

	/**
	 * Refuse what is left after the expression.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a token is left.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function assertEnd(): void {
		$next = $this->peek();
		if ($next !== null) {
			throw new InvalidArgumentException(sprintf('Unexpected "%s" in the metric expression', $next[1]));
		}
	}//end assertEnd()

	/**
	 * Take the next token when it is this operator.
	 *
	 * @param string $operator The operator.
	 *
	 * @return bool Whether it was taken.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function accept(string $operator): bool {
		if ($this->peek() !== ['op', $operator]) {
			return false;
		}

		$this->position++;
		return true;
	}//end accept()

	/**
	 * Take the next token when it is of one of these kinds.
	 *
	 * @param array<int, string> $kinds The kinds.
	 *
	 * @return string|null The token's text, or null when it was not taken.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function acceptKind(array $kinds): ?string {
		$next = $this->peek();
		if (in_array(($next[0] ?? null), $kinds, true) === false) {
			return null;
		}

		$this->position++;
		return $next[1];
	}//end acceptKind()

	/**
	 * Take the next token, which must be of one of these kinds.
	 *
	 * @param array<int, string> $kinds   The kinds.
	 * @param string             $message The refusal when it is something else.
	 *
	 * @return string The token's text.
	 *
	 * @throws InvalidArgumentException When it is something else.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function take(array $kinds, string $message): string {
		return $this->acceptKind(kinds: $kinds) ?? throw new InvalidArgumentException($message);
	}//end take()

	/**
	 * Take the next token, which must be this operator.
	 *
	 * @param string $operator The operator.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is something else.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function expect(string $operator): void {
		if ($this->accept(operator: $operator) === false) {
			throw new InvalidArgumentException(sprintf('The metric expression expects "%s"', $operator));
		}
	}//end expect()

	/**
	 * Take the tokens up to the `)` that closes the bracket just opened, leaving that `)` as the next token.
	 *
	 * @return array<int, array{0: string, 1: string}> The tokens inside the brackets.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function takeBracketed(): array {
		$start = $this->position;
		$depth = 0;
		while (($next = $this->peek()) !== null && ($next !== ['op', ')'] || $depth > 0)) {
			$depth += (int) ($next === ['op', '(']) - (int) ($next === ['op', ')']);
			$this->position++;
		}

		return array_slice($this->tokens, $start, ($this->position - $start));
	}//end takeBracketed()
}//end class
