<?php

/**
 * OpenRegister UpdateRefusal
 *
 * An update the mapping cannot express, refused before any write.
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

use RuntimeException;

/**
 * An update the mapping cannot express, refused before any write.
 *
 * The code is one of the stable codes of design 5.3 (`graph_required`,
 * `foreign_subject`, ...); the IRI is the subject or graph it concerns.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class UpdateRefusal extends RuntimeException {

	/**
	 * Build the refusal.
	 *
	 * @param string $refusal The stable refusal code.
	 * @param string $iri     The subject or graph IRI it concerns.
	 * @param string $detail  What was wrong, for the response detail.
	 */
	public function __construct(
		public readonly string $refusal,
		public readonly string $iri,
		string $detail,
	) {
		parent::__construct(message: $refusal . ': ' . $detail . ' (' . $iri . ')');
	}//end __construct()

	/**
	 * The HTTP status: every mapping refusal is a 400.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function status(): int {
		return 400;
	}//end status()
}//end class
