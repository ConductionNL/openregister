<?php

/**
 * OpenRegister JourneyItemKey: which write of a journey step, and which of its items, a stamp is for.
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
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * A journey write's name and the index of its item; a write that does not repeat has no index.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final readonly class JourneyItemKey {

	/**
	 * Constructor.
	 *
	 * @param string   $name  The write's name.
	 * @param int|null $index The item's index; null for a write that does not repeat.
	 */
	public function __construct(
		public string $name,
		public ?int $index=null,
	) {
	}//end __construct()

	/**
	 * The item as it goes into a stamp: its index, or `once` for a write that does not repeat.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function item(): string {
		if ($this->index === null) {
			return 'once';
		}

		return (string)$this->index;
	}//end item()
}//end class
