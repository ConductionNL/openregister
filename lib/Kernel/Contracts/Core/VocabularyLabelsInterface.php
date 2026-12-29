<?php

/**
 * VocabularyLabelsInterface: the values and labels of a coded property's vocabulary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Lists the values a vocabulary offers, each with its label.
 *
 * The vocabulary is either the one a schema property is declared with or a
 * concept scheme named by its uri. The values are the ones objects store, in
 * the vocabulary's order, as the object editor offers them.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
interface VocabularyLabelsInterface {
	/**
	 * Label by stored value, or null when no vocabulary can be read.
	 *
	 * @param string $schemaRef The schema of a coded property, or '' when a scheme uri is given.
	 * @param string $property  The coded property, or '' when a scheme uri is given.
	 * @param string $schemeUri The uri of a concept scheme, or '' for the property's own vocabulary.
	 *
	 * @return array<string, string>|null
	 */
	public function labels(string $schemaRef, string $property, string $schemeUri): ?array;
}//end interface
