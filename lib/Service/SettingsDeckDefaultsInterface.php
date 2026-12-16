<?php

/**
 * SettingsDeckDefaultsInterface: the deck defaults of SettingsService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;

/**
 * The default deck placement per schema.
 *
 * A role of {@see SettingsServiceInterface}, which extends it.
 */
interface SettingsDeckDefaultsInterface {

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
