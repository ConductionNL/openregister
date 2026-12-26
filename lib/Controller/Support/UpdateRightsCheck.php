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
	 * The schema id the relation names, or null for the object's own schema.
	 *
	 * @var string|null
	 */
	private ?string $schemaId = null;

	/**
	 * Constructor.
	 *
	 * @param string   $userId    The acting user's uid.
	 * @param int|null $subjectId The object or file id, for the denial log.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly ?int $subjectId,
	) {
	}//end __construct()

	/**
	 * The same check, in the schema the relation names.
	 *
	 * @param string|null $schemaId The schema id, or null for the object's own schema.
	 *
	 * @return self The check with that schema.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function inSchema(?string $schemaId): self {
		$check           = new self(userId: $this->userId, subjectId: $this->subjectId);
		$check->schemaId = $schemaId;

		return $check;
	}//end inSchema()

	/**
	 * The schema id the relation names, or null for the object's own schema.
	 *
	 * @return string|null The schema id.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function schemaId(): ?string {
		return $this->schemaId;
	}//end schemaId()
}//end class
