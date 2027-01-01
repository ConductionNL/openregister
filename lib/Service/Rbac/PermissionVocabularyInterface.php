<?php

/**
 * The permission vocabulary: the canonical verbs and the control keys of an authorization block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The constants of PermissionCatalogueInterface, as the union of their halves.
 *
 * Callers that only need to tell a verb from a setting depend on this, not on the catalogue service.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface PermissionVocabularyInterface extends
	RecordVerbsInterface,
	GovernedVerbsInterface,
	BlockControlKeysInterface,
	RuleControlKeysInterface {

	/**
	 * The canonical verbs, with the sentence each one is offered by, record verbs first.
	 *
	 * @var array<string, string>
	 */
	public const CANONICAL = (self::RECORD_VERBS + self::GOVERNED_VERBS);

	/**
	 * Keys of an authorization block that are settings rather than verbs.
	 *
	 * A block mixes rules and behaviour toggles in one object. Reading a toggle as a verb would refuse
	 * every block that carries one, which is most of them, so the list is explicit rather than guessed.
	 *
	 * @var array<int, string>
	 */
	public const CONTROL_KEYS = [...self::BLOCK_CONTROL_KEYS, ...self::RULE_CONTROL_KEYS];
}//end interface
