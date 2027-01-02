<?php

/**
 * OpenRegister FolderBindScope
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;


/**
 * The object a refused folder bind would have attached to: its uuid, register
 * and schema, each null when not known.
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderBindScope {
	/**
	 * Constructor.
	 *
	 * @param string|null $objectUuid The object's uuid, when known.
	 * @param int|null    $register   The object's register id, when known.
	 * @param int|null    $schema     The object's schema id, when known.
	 */
	public function __construct(
		public readonly ?string $objectUuid = null,
		public readonly ?int $register = null,
		public readonly ?int $schema = null,
	) {
	}//end __construct()
}//end class
