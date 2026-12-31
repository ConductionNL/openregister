<?php
/**
 * LinkedFormLookupInterface: finds an object's link to a Forms form.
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

/**
 * Finds the link between one object and one Forms form.
 *
 * The form-link mapper implements it; a task resolver types against it, so it
 * does not depend on the integrations component's mapper.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
interface LinkedFormLookupInterface {
	/**
	 * The form-level link of an object to a form.
	 *
	 * @param string $objectUuid The object's UUID.
	 * @param int    $formId     The Forms form id.
	 *
	 * @return LinkedFormInterface|null The link, or null when the object is not linked to the form.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function findFormLink(string $objectUuid, int $formId): ?LinkedFormInterface;
}//end interface
