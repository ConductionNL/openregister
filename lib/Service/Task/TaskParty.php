<?php

/**
 * One person on a standalone object task: uid, display name and mail address.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * A person on a task; an unknown name or mail address is the empty string.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TaskParty {

	/**
	 * Constructor.
	 *
	 * @param string $uid  The Nextcloud uid.
	 * @param string $name The display name.
	 * @param string $mail The mail address.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly string $name = '',
		public readonly string $mail = '',
	) {

	}//end __construct()
}//end class
