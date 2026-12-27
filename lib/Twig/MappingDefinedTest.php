<?php

/**
 * The `defined` test of mapping templates, for any expression on its left.
 *
 * Twig's own `defined` test refuses, at compile time, anything but a variable
 * or an attribute chain: `(issue.labels|first) is defined` does not compile,
 * and a mapping author has no way to ask the question. For a variable or an
 * attribute chain this test does exactly what Twig's does. For any other
 * expression it answers whether the expression has a value, that is, whether
 * it evaluates to something other than null; mappings render with
 * `strict_variables` off, so a missing part evaluates to null, not an error.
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

use Twig\Attribute\FirstClassTwigCallableReady;
use Twig\Compiler;
use Twig\Node\Expression\SupportDefinedTestInterface;
use Twig\Node\Expression\TestExpression;
use Twig\Node\Node;
use Twig\TwigTest;

/**
 * Compiles `x is defined` for a simple and for any other expression.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingDefinedTest extends TestExpression {

	/**
	 * Constructor.
	 *
	 * @param Node             $node      The tested expression.
	 * @param TwigTest|string  $name      The test.
	 * @param Node|null        $arguments The test arguments (none).
	 * @param int              $lineno    The template line.
	 */
	#[FirstClassTwigCallableReady]
	public function __construct(Node $node, TwigTest|string $name, ?Node $arguments, int $lineno) {
		if ($node instanceof SupportDefinedTestInterface) {
			$node->enableDefinedTest();
		}

		parent::__construct(node: $node, test: $name, arguments: $arguments, lineno: $lineno);
	}//end __construct()

	/**
	 * A simple expression compiles to its own existence check; any other to "is not null".
	 *
	 * @param Compiler $compiler The compiler.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function compile(Compiler $compiler): void {
		$node = $this->getNode(name: 'node');
		if ($node instanceof SupportDefinedTestInterface) {
			$compiler->subcompile(node: $node);
			return;
		}

		$compiler->raw(string: '(null !== (')->subcompile(node: $node)->raw(string: '))');
	}//end compile()

	/**
	 * The test only inspects existence; it coerces nothing to a string.
	 *
	 * @return array<int, string> No child names.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getStringCoercedChildNames(): array {
		return [];
	}//end getStringCoercedChildNames()
}//end class
