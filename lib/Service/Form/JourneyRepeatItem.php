<?php

/**
 * JourneyRepeatItem: one item a repeating journey write commits, with the write it repeats.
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
 * One item of a repeating write: the write, its name, the list item and the ids the step's first commit wrote.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final readonly class JourneyRepeatItem {
	/**
	 * Constructor.
	 *
	 * @param string                $name  The repeating write's name.
	 * @param array<string, mixed>  $write The repeating write.
	 * @param JourneyListItem       $item  The item and its index.
	 * @param array<string, string> $ids   The first commit's ids by write name.
	 */
	public function __construct(
		public string $name,
		public array $write,
		public JourneyListItem $item,
		public array $ids,
	) {
	}//end __construct()
}//end class
