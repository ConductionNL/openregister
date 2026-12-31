<?php

/**
 * SourcedObjectUpdate: the object an object-source update addresses, and the data it writes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * The object id (external key, possibly composite-joined) an update addresses, and its validated data.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class SourcedObjectUpdate {

	/**
	 * Constructor.
	 *
	 * @param string               $id   The object id (external key, possibly composite-joined).
	 * @param array<string, mixed> $data The validated object data.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $id,
		public readonly array $data,
	) {
	}//end __construct()
}//end class
