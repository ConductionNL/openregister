<?php

/**
 * OpenRegister CodedPropertyDeclaration
 *
 * One reader for `x-openregister-concepts`, so the validator, the option
 * builder, the branch filter and the schema editor all agree on what a
 * declaration says.
 *
 * The base keys (`scheme`, `store`, `allowDeprecated`) belong to
 * `property-code-list-from-concept-scheme` and are read here unchanged. This
 * change adds the four that turn a flat list into a usable one: a branch, a
 * leaf rule, a context binding and a rolled-up score (design.md D-3, D-4).
 *
 * A declaration is a value object rather than an array so a typo in a key
 * name fails at the reader rather than three layers down as a silently
 * missing narrowing, which is the exact failure mode this cluster exists to
 * remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vocabulary
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Vocabulary;

/**
 * A property's declared binding to a concept scheme.
 */
class CodedPropertyDeclaration {

	/**
	 * The schema-property annotation this class reads.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-concepts';

	/**
	 * The simple spelling of the same binding: a scheme slug, nothing else.
	 *
	 * Published as a vocabulary modifier in openregister#3883, because that is
	 * what an app forwards through an extending form and what a case-type
	 * editor writes. `CodedPropertyDeclarationFactory` reads both into this one
	 * declaration, so the validator, the option builder and the filter expander
	 * cannot disagree about which properties are coded.
	 *
	 * Unprefixed on purpose. `assertKeysAreInTheVocabulary()` SKIPS every `x-`
	 * key rather than checking it, so a prefixed spelling is accepted by the
	 * save path without ever being published or validated; this one is both.
	 */
	public const SIMPLE_ANNOTATION = 'conceptScheme';

	/**
	 * The concept scheme's uri.
	 *
	 * @var string
	 */
	public readonly string $scheme;

	/**
	 * Whether values are stored as `uri` or as `notation`.
	 *
	 * @var string
	 */
	public readonly string $store;

	/**
	 * Whether a deprecated concept may still be written.
	 *
	 * @var boolean
	 */
	public readonly bool $allowDeprecated;

	/**
	 * The branch root's uri, when the property is bound to one.
	 *
	 * @var string|null
	 */
	public readonly ?string $branch;

	/**
	 * Whether only leaf concepts may be written.
	 *
	 * @var boolean
	 */
	public readonly bool $leafOnly;

	/**
	 * How deep the branch walk goes.
	 *
	 * @var integer|null
	 */
	public readonly ?int $maxDepth;

	/**
	 * The property whose value narrows the option set.
	 *
	 * @var string|null
	 */
	public readonly ?string $contextProperty;

	/**
	 * The declared context key that narrows the option set.
	 *
	 * @var string|null
	 */
	public readonly ?string $contextKey;

	/**
	 * The property a rolled-up score is written to.
	 *
	 * @var string|null
	 */
	public readonly ?string $scoreProperty;

	/**
	 * Constructor.
	 *
	 * The grouped inputs are flattened onto this declaration's own properties,
	 * so every reader keeps reading `$declaration->branch` and friends.
	 *
	 * @param string          $scheme        The concept scheme's uri.
	 * @param CodedValueRules $rules         Storage form, deprecated and leaf rules.
	 * @param CodedNarrowing  $narrowing     Branch, depth and context narrowing.
	 * @param string|null     $scoreProperty The property a rolled-up score is written to.
	 */
	public function __construct(
		string $scheme,
		CodedValueRules $rules = new CodedValueRules(),
		CodedNarrowing $narrowing = new CodedNarrowing(),
		?string $scoreProperty = null,
	) {
		$this->scheme = $scheme;
		$this->takeRules(rules: $rules);
		$this->takeNarrowing(narrowing: $narrowing);
		$this->scoreProperty = $scoreProperty;
	}//end __construct()

	/**
	 * Flatten the storage form, deprecated and leaf rules onto this declaration.
	 *
	 * @param CodedValueRules $rules Storage form, deprecated and leaf rules.
	 *
	 * @return void
	 */
	private function takeRules(CodedValueRules $rules): void {
		$this->store = $rules->store;
		$this->allowDeprecated = $rules->allowDeprecated;
		$this->leafOnly = $rules->leafOnly;
	}//end takeRules()

	/**
	 * Flatten the branch, depth and context narrowing onto this declaration.
	 *
	 * @param CodedNarrowing $narrowing Branch, depth and context narrowing.
	 *
	 * @return void
	 */
	private function takeNarrowing(CodedNarrowing $narrowing): void {
		$this->branch = $narrowing->branch;
		$this->maxDepth = $narrowing->maxDepth;
		$this->contextProperty = $narrowing->contextProperty;
		$this->contextKey = $narrowing->contextKey;
	}//end takeNarrowing()

	/**
	 * Whether the option set is narrowed by something outside the scheme.
	 *
	 * @return boolean True when a context property or key is declared.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function isContextBound(): bool {
		return ($this->contextProperty !== null || $this->contextKey !== null);
	}//end isContextBound()

	/**
	 * Whether a concept belongs to this declaration's context subset.
	 *
	 * A concept declares the contexts it serves in its own `contexts` list. A
	 * concept that declares none serves every context, which is what keeps a
	 * scheme written before this change working under a context-bound property
	 * instead of emptying its picker.
	 *
	 * @param array<string,mixed> $concept The concept's decoded object data.
	 * @param string|null $context The context value in play.
	 *
	 * @return boolean True when the concept is in the subset.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function matchesContext(array $concept, ?string $context): bool {
		if ($this->isContextBound() === false || $context === null || $context === '') {
			return true;
		}

		return $this->declaresContext(concept: $concept, context: $context);
	}//end matchesContext()

	/**
	 * Whether the concept names this context among the ones it serves.
	 *
	 * A concept that declares no contexts (absent, empty, or not a list) serves
	 * every context, so it matches. Otherwise the context must be named.
	 *
	 * @param array<string,mixed> $concept The concept's decoded object data.
	 * @param string $context The context value in play.
	 *
	 * @return boolean True when the concept serves this context.
	 */
	private function declaresContext(array $concept, string $context): bool {
		$declared = ($concept['contexts'] ?? null);
		if (is_string($declared) === true) {
			$declared = [$declared];
		}

		if (is_array($declared) === false || $declared === []) {
			return true;
		}

		return in_array(needle: $context, haystack: $declared, strict: true);
	}//end declaresContext()
}//end class
