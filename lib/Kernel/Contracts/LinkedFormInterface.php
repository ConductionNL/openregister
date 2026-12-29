<?php
/**
 * LinkedFormInterface: what a task reads of an object's link to a Forms form.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTime;

/**
 * The cached snapshot of one object's link to a Forms form, as a task reads it.
 *
 * The form-link entity implements it, so a reader outside the integrations
 * component needs neither the entity nor its mapper.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
interface LinkedFormInterface {
	/**
	 * The form's share hash, which opens it for filling in.
	 *
	 * @return string|null The hash, or null when none was cached.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function getFormHash(): ?string;

	/**
	 * The form's title at the time of linking.
	 *
	 * @return string|null The title, or null when none was cached.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function getTitle(): ?string;

	/**
	 * The form's status at the time of linking.
	 *
	 * @return string|null The status, or null when none was cached.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function getStatus(): ?string;

	/**
	 * When the form stops accepting answers.
	 *
	 * @return DateTime|null The expiry, or null when the form does not expire.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function getExpiresAt(): ?DateTime;
}//end interface
