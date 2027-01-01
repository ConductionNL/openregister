<?php

/**
 * OpenRegister ObjectTerm
 *
 * The object term of one triple, with the subject it belongs to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

/**
 * The object term of one triple, with the subject it belongs to.
 *
 * TermConverter reads the term's kind, lexical value and language, and
 * names the subject when it refuses the term.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class ObjectTerm {

	/**
	 * The term kind: `iri`, `literal` or `bnode`.
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * The IRI or the literal's lexical form.
	 *
	 * @var string
	 */
	public readonly string $value;

	/**
	 * The literal's language tag, or null.
	 *
	 * @var string|null
	 */
	public readonly ?string $lang;

	/**
	 * Read the parser's term.
	 *
	 * @param array<string,mixed> $term    The parser's term (`type`, `value`, `lang`, `datatype`).
	 * @param string              $subject The subject IRI, for the refusal detail.
	 */
	public function __construct(
		array $term,
		public readonly string $subject,
	) {
		$this->type  = (string) ($term['type'] ?? '');
		$this->value = (string) ($term['value'] ?? '');
		$lang = null;
		if (isset($term['lang']) === true) {
			$lang = (string) $term['lang'];
		}

		$this->lang = $lang;
	}//end __construct()

	/**
	 * The refusal for this term when it does not fit the property.
	 *
	 * @return UpdateRefusal
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function mismatch(): UpdateRefusal {
		return new UpdateRefusal(refusal: 'datatype_mismatch', iri: $this->subject, detail: 'the value "' . $this->value . '" does not fit the property');
	}//end mismatch()
}//end class
