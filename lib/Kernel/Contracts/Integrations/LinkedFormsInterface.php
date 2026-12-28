<?php

/**
 * OpenRegister Kernel Contracts — Linked Forms Interface
 *
 * Reads the Forms form linked to an object, for areas outside the forms integration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Finds the form-level link between an object and a Nextcloud Forms form.
 *
 * Task forms (Processes) ask; the forms integration (Integrations) answers
 * from its link rows and is bound to this contract.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
interface LinkedFormsInterface {
	/**
	 * Find the form-level link for the given object and form.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param int    $formId     The Nextcloud Forms form id.
	 *
	 * @return LinkedForm|null The link's snapshot, or null when the object has no link to the form.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function findFormLink(string $objectUuid, int $formId): ?LinkedForm;
}//end interface
