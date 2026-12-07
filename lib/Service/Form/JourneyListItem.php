<?php

/**
 * JourneyListItem: one item of a list answer and its index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * One item of the list answer a repeating write goes over.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final readonly class JourneyListItem {
	/**
	 * Constructor.
	 *
	 * @param int                  $index  Its position in the list.
	 * @param array<string, mixed> $values Its fields.
	 */
	public function __construct(
		public int $index,
		public array $values,
	) {
	}//end __construct()
}//end class
