<?php

/**
 * Core port: whether object search ignores accents, and whether it can.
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
 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The administrator's accent folding choice and the database's ability to fold, for the settings screen.
 *
 * Core owns the stored choice and the probe of the magic tables' database; the settings area reads and
 * writes them through this port.
 */
interface AccentFoldingStateInterface {

	/**
	 * The reason given on a platform that cannot fold, and when the probe fails or cannot run.
	 */
	public const REASON_UNSUPPORTED = 'the database platform does not support accent-insensitive search';

	/**
	 * Whether the administrator wants object search to ignore accents (on unless switched off).
	 *
	 * @return bool
	 */
	public function enabled(): bool;

	/**
	 * Store the administrator's choice.
	 *
	 * @param bool $enabled Whether object search is to ignore accents.
	 *
	 * @return void
	 */
	public function store(bool $enabled): void;

	/**
	 * Why the database cannot fold accents, or '' when it can; a failed check gives REASON_UNSUPPORTED.
	 *
	 * @return string
	 */
	public function unavailableReason(): string;
}//end interface
