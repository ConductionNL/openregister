<?php

/**
 * The object one cascade restore item is about, as the caller may be shown it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

/**
 * The uuid, the schema name and whether the caller may read the object.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreSubject {
	/**
	 * Constructor.
	 *
	 * @param string      $uuid    The object's uuid.
	 * @param string|null $schema  The schema the object is in, as the caller may name it.
	 * @param bool        $visible Whether the caller may read the object, so may be told its uuid.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: the flag is a named readonly field.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly ?string $schema=null,
		public readonly bool $visible=false,
	) {
	}//end __construct()
}//end class
