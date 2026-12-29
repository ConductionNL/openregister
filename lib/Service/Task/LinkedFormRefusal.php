<?php

/**
 * OpenRegister Linked Form Refusal
 *
 * Why a task's linked Forms form cannot be filled in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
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

namespace OCA\OpenRegister\Service\Task;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedForm;
use OCP\IL10N;

/**
 * The reason a performer reads when the form linked to a task's subject is not usable.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
final class LinkedFormRefusal {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations, for the reason a performer reads.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Why a linked form cannot be filled in: its status, or its expiry.
	 *
	 * @param LinkedForm $link The link's snapshot.
	 *
	 * @return string|null The reason, or null when the form is usable.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function reasonFor(LinkedForm $link): ?string {
		$status = (string)($link->status ?? 'open');
		if (in_array($status, ['archived', 'closed', 'draft'], true) === true) {
			return $this->l10n->t('The form is %1$s and cannot be filled in.', [$status]);
		}

		$expiresAt = $link->expiresAt;
		if ($expiresAt !== null && $expiresAt < new DateTime()) {
			return $this->l10n->t('The form expired on %1$s and cannot be filled in.', [$expiresAt->format('Y-m-d')]);
		}

		return null;
	}//end reasonFor()
}//end class
