<?php
/**
 * WriteValidatorInterface: a validator that runs on every object write after JSON Schema accepted it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * A validator on the engine's object write path, such as SHACL.
 *
 * The engine calls every registered implementation after JSON Schema has
 * accepted the object, in registration order, and merges their outcomes: any
 * refusal refuses the write, and each validator's metadata is stored in the
 * object's `validation` block under the validator's key. An implementation
 * reads related objects only through the object service contracts and owns no
 * table, SQL or access rules of its own.
 *
 * Not to be confused with \OCA\OpenRegister\Kernel\Contracts\ObjectWriteValidatorInterface,
 * an event listener contract for area-owned write rules.
 */
interface WriteValidatorInterface {

	/**
	 * The key this validator's metadata is stored under in the object's `validation` block.
	 *
	 * @return string For example `shacl`.
	 */
	public function key(): string;

	/**
	 * Judge one write.
	 *
	 * @param ObjectWriteContext $context The object to store and what it is stored in.
	 *
	 * @return WriteValidationOutcome The entries, whether to refuse, and the metadata to store.
	 */
	public function validate(ObjectWriteContext $context): WriteValidationOutcome;
}//end interface
