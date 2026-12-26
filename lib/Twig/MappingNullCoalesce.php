<?php

/**
 * `a ?? b` in mapping templates, for any expression on the left.
 *
 * Twig builds `??` on its `defined` test, so `(issue.labels|first) ?? 'none'`
 * or `(a ~ b) ?? c` fails to compile. For a variable or an attribute chain
 * this parser builds Twig's own node, unchanged. For any other left side it
 * builds {@see MappingNullCoalesceBinary}, which is PHP's `??`: the right side
 * when the left evaluates to null.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Twig
 * @package  OCA\OpenRegister\Twig
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Twig;

use Twig\ExpressionParser\AbstractExpressionParser;
use Twig\ExpressionParser\InfixAssociativity;
use Twig\ExpressionParser\InfixExpressionParserInterface;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\Binary\NullCoalesceBinary;
use Twig\Node\Expression\SupportDefinedTestInterface;
use Twig\Parser;
use Twig\Token;

/**
 * Parses `??` with the same precedence and associativity as Twig.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingNullCoalesce extends AbstractExpressionParser implements InfixExpressionParserInterface {

	/**
	 * Twig's precedence for `??`.
	 */
	private const PRECEDENCE = 300;

	/**
	 * Parse the right side and build the node for the left side's kind.
	 *
	 * @param Parser             $parser The parser.
	 * @param AbstractExpression $left   The left side.
	 * @param Token              $token  The operator token.
	 *
	 * @return AbstractExpression The node.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function parse(Parser $parser, AbstractExpression $left, Token $token): AbstractExpression {
		$right = $parser->parseExpression(self::PRECEDENCE);
		if ($left instanceof SupportDefinedTestInterface) {
			return new NullCoalesceBinary($left, $right, $token->getLine());
		}

		return new MappingNullCoalesceBinary($left, $right, $token->getLine());
	}//end parse()

	/**
	 * The operator.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return '??';
	}//end getName()

	/**
	 * Twig's precedence for `??`.
	 *
	 * @return int The precedence.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getPrecedence(): int {
		return self::PRECEDENCE;
	}//end getPrecedence()

	/**
	 * `a ?? b ?? c` reads as `a ?? (b ?? c)`.
	 *
	 * @return InfixAssociativity Right.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getAssociativity(): InfixAssociativity {
		return InfixAssociativity::Right;
	}//end getAssociativity()
}//end class
