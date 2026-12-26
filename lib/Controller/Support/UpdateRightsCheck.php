<?php

/**
 * Who asks for update rights on an object, and what to log when the schema does not load.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The acting user, the schema id the relation names (null: the object's own), and the subject id for the log.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class UpdateRightsCheck {
	/**
	 * Constructor.
	 *
	 * @param string      $userId    The acting user's uid.
	 * @param string|null $schemaId  The schema id the relation names, or null for the object's own schema.
	 * @param int|null    $subjectId The object or file id, for the denial log.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly ?string $schemaId,
		public readonly ?int $subjectId,
	) {
	}//end __construct()
}//end class
