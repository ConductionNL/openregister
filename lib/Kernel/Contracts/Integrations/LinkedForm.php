<?php

/**
 * OpenRegister Kernel Contracts — Linked Form
 *
 * What another area reads of the Forms form linked to an object.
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

use DateTimeInterface;

/**
 * The cached snapshot of a form-level link between an object and a Nextcloud Forms form.
 *
 * The forms integration (Integrations) owns the link rows; a task form
 * (Processes) only needs these four values to describe and refuse a form.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
final class LinkedForm {
	/**
	 * Constructor.
	 *
	 * @param string|null            $formHash  The form's public hash.
	 * @param string|null            $title     The form's title as cached on the link.
	 * @param string|null            $status    The form's status as cached on the link.
	 * @param DateTimeInterface|null $expiresAt When the form stops taking answers.
	 */
	public function __construct(
		public readonly ?string $formHash,
		public readonly ?string $title,
		public readonly ?string $status,
		public readonly ?DateTimeInterface $expiresAt,
	) {
	}//end __construct()
}//end class
