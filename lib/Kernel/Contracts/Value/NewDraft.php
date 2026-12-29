<?php

/**
 * OpenRegister NewDraft
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * A named draft to make of a live object: its key, name, changed fields and maker.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */
final class NewDraft {

	/**
	 * Constructor for NewDraft.
	 *
	 * @param string               $key     The draft key.
	 * @param string               $name    A human-readable name; the key when empty.
	 * @param array<string, mixed> $changes The changed fields.
	 * @param string               $actor   The user making the draft.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $name,
		public readonly array $changes,
		public readonly string $actor,
	) {
	}//end __construct()
}//end class
