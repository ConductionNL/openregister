<?php

/**
 * Keeps an input field named `_key` readable inside a loop.
 *
 * Twig stores the key of a `{% for v in list %}` loop in the context variable
 * `_key`, so inside every loop a mapping input field `_key` (which list
 * explodes and paged sources put on items) reads as the loop index instead.
 * This visitor gives a loop without an explicit key variable an internal key
 * name no input uses. A loop that names its key (`{% for k, v in list %}`)
 * is left alone.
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

use Twig\Environment;
use Twig\Node\Expression\Variable\AssignContextVariable;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Renames the implicit loop key of every `for` loop.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingLoopKeyVisitor implements NodeVisitorInterface {

	/**
	 * The context variable Twig gives an implicit loop key.
	 */
	public const TWIG_LOOP_KEY = '_key';

	/**
	 * The context variable a mapping loop keeps its implicit key in instead.
	 */
	public const LOOP_KEY = '__mapping_loop_key';

	/**
	 * Rename the implicit key of a loop.
	 *
	 * Twig's parser names the key `_key` when the template names none, so a
	 * loop key called `_key` here is the implicit one, unless the template
	 * wrote `{% for _key, v in list %}`, which this cannot tell apart and
	 * which is treated the same.
	 *
	 * @param Node        $node The node.
	 * @param Environment $env  The environment.
	 *
	 * @return Node The node.
	 *
	 * @inheritDoc
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function enterNode(Node $node, Environment $env): Node {
		if ($node instanceof ForNode === false) {
			return $node;
		}

		$key = $node->getNode('key_target');
		if ($key->getAttribute('name') === self::TWIG_LOOP_KEY) {
			$node->setNode('key_target', new AssignContextVariable(self::LOOP_KEY, $key->getTemplateLine()));
		}

		return $node;
	}//end enterNode()

	/**
	 * Nothing to do on the way out.
	 *
	 * @param Node        $node The node.
	 * @param Environment $env  The environment.
	 *
	 * @return Node The node.
	 *
	 * @inheritDoc
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function leaveNode(Node $node, Environment $env): Node {
		return $node;
	}//end leaveNode()

	/**
	 * Run with the default priority.
	 *
	 * @return int The priority.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getPriority(): int {
		return 0;
	}//end getPriority()
}//end class
