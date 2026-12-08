<?php

/**
 * MagicSetterNamedArgumentRule: a named argument to an entity's magic setter sets nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\PHPStan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Refuse `$entity->setFoo(foo: $value)` where `setFoo` exists only through `__call`.
 *
 * `OCP\AppFramework\Db\Entity::__call()` hands the arguments to `setter()`, which
 * reads `$args[0]`. A named argument arrives under its name, so the setter is
 * called with nothing and the property silently keeps its old value (#2502,
 * #2506). The receiver's type decides, not the method name: an entity that
 * declares `setFoo` itself takes named arguments like any method, and so does
 * every non-entity receiver (a Symfony command's `setName(name: ...)`).
 *
 * A nullsafe call (`$entity?->setFoo(foo: ...)`) is covered too: PHPStan visits
 * it as a plain method call on the non-null type.
 *
 * @implements Rule<MethodCall>
 *
 * @spec exclude analysis rule for issue #2509, not app behaviour
 */
final class MagicSetterNamedArgumentRule implements Rule {

	/**
	 * The Nextcloud entity base whose `__call` drops named arguments.
	 */
	private const ENTITY = 'OCP\AppFramework\Db\Entity';

	/**
	 * The node type this rule visits.
	 *
	 * @return string The node class.
	 */
	public function getNodeType(): string {
		return MethodCall::class;
	}//end getNodeType()

	/**
	 * The errors for one method call: one per entity class whose setter is magic.
	 *
	 * @param MethodCall $node  The call.
	 * @param Scope      $scope The scope it is analysed in.
	 *
	 * @return list<IdentifierRuleError> The errors.
	 */
	public function processNode(Node $node, Scope $scope): array {
		$method = $this->magicCandidate(node: $node);
		if ($method === null) {
			return [];
		}

		$errors = [];
		foreach ($scope->getType($node->var)->getObjectClassReflections() as $class) {
			if ($class->is(self::ENTITY) === false || $class->hasNativeMethod($method) === true) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(
				sprintf(
					'Named argument to the magic setter %s::%s() sets nothing: Entity::__call() reads $args[0]. Pass the value positionally.',
					$class->getName(),
					$method
				)
			)->identifier('openregister.magicSetterNamedArgument')->build();
		}

		return $errors;
	}//end processNode()

	/**
	 * The setter name when the call is a `set*` call with a named argument, else null.
	 *
	 * @param MethodCall $node The call.
	 *
	 * @return string|null The method name.
	 */
	private function magicCandidate(MethodCall $node): ?string {
		if (($node->name instanceof Identifier) === false) {
			return null;
		}

		$method = $node->name->toString();
		if (str_starts_with(strtolower($method), 'set') === false || $node->isFirstClassCallable() === true) {
			return null;
		}

		foreach ($node->getArgs() as $arg) {
			if ($arg instanceof Arg && $arg->name !== null) {
				return $method;
			}
		}

		return null;
	}//end magicCandidate()
}//end class
