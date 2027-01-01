<?php

/**
 * Keys of an authorization block that are flags and rule settings rather than verbs.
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

use OCA\OpenRegister\Service\Authorization\AuthorizationBlock;

/**
 * The second half of PermissionCatalogueInterface::CONTROL_KEYS.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface RuleControlKeysInterface {

	/**
	 * Flags and rule settings of a block.
	 *
	 * @var array<int, string>
	 */
	public const RULE_CONTROL_KEYS = [
		// `audit: true` on a PROPERTY's block records every reveal of that value (RevealCollector,
		// sensitive-field-reveal-audit); SchemaMapper::validateRevealAudit() checks its shape.
		RevealCollector::AUDIT_KEY,
		// `reveal: explicit` keeps the value masked until a read asks for it (ExplicitReveal);
		// Schema::validateRevealValue() checks its value.
		ExplicitReveal::KEY,
		// `conditions.<action>` holds condition scopes, read by AuthorizationBlock::normalise()
		// (access-owner-and-condition-scopes): a map of actions, not a verb.
		AuthorizationBlock::CONDITIONS_KEY,
		// `onUndecidable: closed|open` says what an undecidable access question means
		// (UndecidablePosture); AuthorizationControlKeys checks its value.
		UndecidablePosture::KEY,
	];
}//end interface
