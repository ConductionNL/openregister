<?php

/**
 * OpenRegister note author verdict
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use Throwable;

/**
 * Whether an account holds `noteAs` on a record: the right to file a note on it under another account.
 *
 * Only a block that DECLARES `noteAs` (on the schema, or on the object, which
 * replaces the schema's key) can admit anybody: an absent or empty `noteAs`
 * leaves the right to administrators, as `assign` does. A declared verb is
 * decided by the one evaluator, so denies, private scopes and object grants
 * apply as for every other verb. Every verdict fails closed.
 *
 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteAuthorVerdict {

	/**
	 * The verb.
	 *
	 * @var string
	 */
	public const VERB = 'noteAs';

	/**
	 * Constructor.
	 *
	 * @param PermissionHandlerInterface $permissions The rules.
	 */
	public function __construct(
		private readonly PermissionHandlerInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Whether the account holds `noteAs` on the record.
	 *
	 * @param string       $userId The account.
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when `noteAs` is declared and the account holds it; false otherwise, and on any error.
	 *
	 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
	 */
	public function mayNoteAs(string $userId, Schema $schema, ObjectEntity $object): bool {
		try {
			$declared = ($this->permissions->resolveAuthorization(schema: $schema, object: $object)[self::VERB] ?? null);
			if (is_array($declared) === false || $declared === []) {
				return false;
			}

			$ask = (new PermissionAsk(schema: $schema, action: self::VERB))
				->askedBy(userId: $userId, objectOwner: $object->getOwner())
				->about(object: $object, register: null);

			return $this->permissions->hasPermission(ask: $ask);
		} catch (Throwable $e) {
			return false;
		}
	}//end mayNoteAs()
}//end class
