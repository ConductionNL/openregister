<?php

/**
 * AdvisoryLockWrite: one write of an advisory lock row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The lock key, the raw value read before and the raw value to store: the three
 * things every step of writing an advisory lock row needs together.
 */
final class AdvisoryLockWrite {

	/**
	 * Constructor.
	 *
	 * @param string      $key      The app-config key of the lock.
	 * @param string|null $previous The raw lock read before the write; null when no row existed.
	 * @param string      $next     The raw lock to store.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $key,
		public readonly ?string $previous,
		public readonly string $next,
	) {
	}//end __construct()
}//end class
