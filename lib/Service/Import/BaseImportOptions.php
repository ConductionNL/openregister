<?php

/**
 * BaseImportOptions: the choices an administrator confirms a whole-base import with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * The proposal changes, conflict policy, trial and views choice of a whole-base import.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseImportOptions {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $overrides Changes to the proposal: `register` {title, slug}, `schemas` {table: {title, slug}}.
	 * @param string|null          $policy    The conflict policy; upsert when null.
	 * @param bool                 $trial     Whether only the first TRIAL_ROWS rows of each table are imported.
	 * @param bool                 $views     Whether the base's record views become saved views.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The trial and views choices are the administrator's toggles.
	 */
	public function __construct(
		public readonly array $overrides=[],
		public readonly ?string $policy=null,
		public readonly bool $trial=false,
		public readonly bool $views=false,
	) {
	}//end __construct()
}//end class
