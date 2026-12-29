<?php

/**
 * OpenRegister Linked Form Reader
 *
 * Answers the linked-form contract from the forms integration's link rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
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

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\FormLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedForm;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedFormsInterface;

/**
 * Reads a form-level link row and hands other areas only its snapshot.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
final class LinkedFormReader implements LinkedFormsInterface {
	/**
	 * Constructor.
	 *
	 * @param FormLinkMapperInterface $formLinks The link rows.
	 */
	public function __construct(
		private readonly FormLinkMapperInterface $formLinks,
	) {
	}//end __construct()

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
	#[\Override]
	public function findFormLink(string $objectUuid, int $formId): ?LinkedForm {
		$link = $this->formLinks->findFormLink(objectUuid: $objectUuid, formId: $formId);
		if ($link === null) {
			return null;
		}

		return new LinkedForm(
			formHash: $link->getFormHash(),
			title: $link->getTitle(),
			status: $link->getStatus(),
			expiresAt: $link->getExpiresAt()
		);
	}//end findFormLink()
}//end class
