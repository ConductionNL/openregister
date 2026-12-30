<?php

/**
 * How the running single-object save resolves, and whether it is a dry-run preview.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * The per-save verdict SaveObject keeps between a save and the caller that reads it.
 *
 * `outcome` is how the most recently completed save resolved (`created`, `updated`,
 * `unchanged`, or null before the first save); the outermost frame writes it last, so
 * it answers for the save the caller asked about. `previewing` is set around exactly one
 * row of a dry-run streaming batch. Nothing may hold either across saves.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class SaveVerdict {
	/**
	 * How the most recently completed save resolved, or null before the first save.
	 *
	 * @var string|null
	 */
	public ?string $outcome = null;

	/**
	 * Whether the row being saved belongs to a dry-run streaming batch.
	 *
	 * While it is set, the save runs with `persist: false` and additionally: still refuses a
	 * register or schema this organisation only consumes, refuses a schema served from an
	 * external source, writes no cascaded or inversely related object, and publishes the
	 * verdict the real write would have reached.
	 *
	 * @var boolean
	 */
	public bool $previewing = false;
}//end class
