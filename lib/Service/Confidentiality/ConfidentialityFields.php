<?php

/**
 * OpenRegister Confidentiality Fields
 *
 * A confidentiality block as written, beside the properties of the schema
 * it is declared on: what the block's property entries are checked against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

/**
 * A confidentiality block and the schema properties it names.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
 */
final class ConfidentialityFields {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $block      The block as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 */
	public function __construct(
		public readonly array $block,
		public readonly array $properties,
	) {
	}//end __construct()

	/**
	 * The value the block writes under one entry, null when it writes none.
	 *
	 * @param string $key The entry, such as `tierProperty`.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
	 */
	public function entry(string $key): mixed {
		return ($this->block[$key] ?? null);
	}//end entry()
}//end class
