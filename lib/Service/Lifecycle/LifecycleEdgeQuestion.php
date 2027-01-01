<?php

/**
 * OpenRegister lifecycle edge question.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * What {@see LifecycleEdgeVerdicts} asks an edge's guard: may this reader make this move on this object?
 *
 * Built once per list with the object and the reader, then narrowed per move
 * with {@see self::forAction()}. The input fields each edge declares ride
 * along, so a guard that answers inputs may offer only those. Immutable: each
 * `with`/`for` method returns a copy.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleEdgeQuestion {
	/**
	 * The input fields each edge declares, by edge id.
	 *
	 * @var array<string, list<string>>
	 */
	private array $declared = [];

	/**
	 * The move asked about, '' until {@see self::forAction()} narrows the question.
	 *
	 * @var string
	 */
	private string $action = '';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $object The object payload at its current state.
	 * @param string               $userId The reader, '' when no user is signed in.
	 */
	public function __construct(
		public readonly array $object,
		public readonly string $userId,
	) {
	}//end __construct()

	/**
	 * The same question carrying the input fields each edge declares.
	 *
	 * @param array<string, list<string>> $declared The declared input fields, by edge id.
	 *
	 * @return self A copy carrying them.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function withDeclared(array $declared): self {
		$copy = clone $this;
		$copy->declared = $declared;

		return $copy;
	}//end withDeclared()

	/**
	 * The same question about one move.
	 *
	 * @param string $action The move's edge id.
	 *
	 * @return self A copy about that move.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function forAction(string $action): self {
		$copy = clone $this;
		$copy->action = $action;

		return $copy;
	}//end forAction()

	/**
	 * The move asked about, '' when the question is not narrowed to one.
	 *
	 * @return string The edge id.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function action(): string {
		return $this->action;
	}//end action()

	/**
	 * The input fields the move asked about declares.
	 *
	 * @return list<string> The field names, empty when the edge declares none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function declaredInputs(): array {
		return $this->declared[$this->action] ?? [];
	}//end declaredInputs()
}//end class
