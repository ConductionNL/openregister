<?php

/**
 * OpenRegister ShapeTermSet
 *
 * The constraints and unexpressed keywords collected for one property shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * Collects the constraints of one property shape, by full predicate IRI, and the
 * JSON Schema keywords that have no SHACL form.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class ShapeTermSet {

	/**
	 * The constraints by full predicate IRI.
	 *
	 * @var array<string, list<mixed>>
	 */
	private array $constraints = [];

	/**
	 * The keywords without a SHACL form, each with its reason.
	 *
	 * @var list<string>
	 */
	private array $notExpressed = [];

	/**
	 * Sets a constraint, replacing any earlier value of the same predicate.
	 *
	 * @param string      $predicate The full predicate IRI.
	 * @param list<mixed> $values    Its values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function set(string $predicate, array $values): void {
		$this->constraints[$predicate] = $values;
	}//end set()

	/**
	 * Removes a constraint.
	 *
	 * @param string $predicate The full predicate IRI.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function remove(string $predicate): void {
		unset($this->constraints[$predicate]);
	}//end remove()

	/**
	 * Records a keyword that has no SHACL form.
	 *
	 * @param string $reason The keyword and why it is not expressed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function note(string $reason): void {
		$this->notExpressed[] = $reason;
	}//end note()

	/**
	 * The collected terms.
	 *
	 * @return array{constraints: array<string, list<mixed>>, notExpressed: list<string>}
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function toArray(): array {
		return ['constraints' => $this->constraints, 'notExpressed' => $this->notExpressed];
	}//end toArray()
}//end class
