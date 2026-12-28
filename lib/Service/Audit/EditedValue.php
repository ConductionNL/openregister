<?php

/**
 * OpenRegister EditedValue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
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

namespace OCA\OpenRegister\Service\Audit;

/**
 * A value before and after an edit, as EntityEditAuditor compares it.
 *
 * Either side is null when the value was absent.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class EditedValue {

	/**
	 * Constructor.
	 *
	 * @param mixed $before The value before, null when absent.
	 * @param mixed $after  The value after, null when absent.
	 */
	public function __construct(
		public readonly mixed $before,
		public readonly mixed $after,
	) {
	}//end __construct()

	/**
	 * The edit of one key of this value, when both sides are maps.
	 *
	 * @param string|int $key The key.
	 *
	 * @return self The key's value before and after, null on a side that lacks it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function at(string|int $key): self {
		return new self(before: ((array)($this->before ?? []))[$key] ?? null, after: ((array)($this->after ?? []))[$key] ?? null);
	}//end at()
}//end class
