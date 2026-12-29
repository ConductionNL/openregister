<?php

/**
 * The canonical verbs beyond reading and writing a record: governance, files and grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The second half of PermissionCatalogueInterface::CANONICAL.
 *
 * `export` is the verb `ExportRightService` resolves on every export path; while no administrator has
 * written it into a schema's block it falls back to that schema's `read` grant. `manage` edits the rules
 * themselves, and is the verb a deny may not take from the last principal holding it. `assign` hands work
 * to somebody and is not implied by `update` (ledger row 13.40, ADR-010). `readGrants` admits a caller to
 * an object's grants list and has no fallback ({@see AccessReviewGate}). `noteAs` files a note under another
 * account and, like `assign`, is an administrator's until a block declares it
 * ({@see \OCA\OpenRegister\Kernel\Contracts\ObjectNoteAsRightsInterface}).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface GovernedVerbsInterface {

	/**
	 * The governed verbs, with the sentence each one is offered by.
	 *
	 * @var array<string, string>
	 */
	public const GOVERNED_VERBS = [
		'export' => 'Take the objects of a schema off this instance as a file.',
		'manage' => 'Change the access rules themselves, including roles and grants.',
		'assign' => 'Hand the work on an object to somebody else.',
		'readFiles' => 'Read the files of an object.',
		'addFiles' => 'Add a file to an object, or change one of its files.',
		'deleteFiles' => 'Delete a file of an object.',
		'readGrants' => 'See who can open an object and where each grant came from.',
		'noteAs' => 'File a note on an object under another account.',
	];
}//end interface
