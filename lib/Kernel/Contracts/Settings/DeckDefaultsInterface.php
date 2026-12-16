<?php

/**
 * DeckDefaultsInterface: one role of AppSettingsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Settings;

use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;

/**
 * The default deck placement of a schema: read it and set it.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface DeckDefaultsInterface {

	/**
	 * Get the persisted Deck default board+stack for a schema (or null).
	 *
	 * @param string $schemaSlug Schema slug or numeric id used to scope the default.
	 *
	 * @return array{boardId:int,stackId:int}|null Default pair, or null when none has been recorded yet.
	 *
	 * @spec openspec/specs/integration-deck/spec.md
	 */
	public function getDeckDefault(string $schemaSlug): ?array;

	/**
	 * Persist the Deck default board+stack for a schema. Overwrites any prior value.
	 *
	 * @param string        $schemaSlug Schema slug or numeric id used to scope the default.
	 * @param DeckPlacement $placement  The NC Deck board id and the stack id on that board.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-deck/spec.md
	 */
	public function setDeckDefault(string $schemaSlug, DeckPlacement $placement): void;
}//end interface
