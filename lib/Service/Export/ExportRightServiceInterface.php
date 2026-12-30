<?php

/**
 * ExportRightServiceInterface: what the export controllers, bulk actions and services use of ExportRightService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Configuration\ExportRightInterface;

/**
 * Whether a caller may export, and the principals a row grant names.
 *
 * Callers type against this interface and resolve it from the container; the
 * contract bindings bind it to ExportRightService.
 */
interface ExportRightServiceInterface extends ExportRightInterface {

	/**
	 * The principal an anonymous caller acts as.
	 *
	 * @var string
	 */
	public const PUBLIC_PRINCIPAL = 'public';

	/**
	 * The principal every signed-in caller is.
	 *
	 * @var string
	 */
	public const AUTHENTICATED_PRINCIPAL = 'authenticated';

	/**
	 * The refusal for the session's caller, or null when they may export.
	 *
	 * @param Schema|null       $schema The schema being exported, when it resolves.
	 * @param ObjectEntity|null $object The one object the export is about, when there is one.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function refusalFor(?Schema $schema, ?ObjectEntity $object = null): ?ExportRefusedException;

	/**
	 * The refusal for the session's caller exporting a list, or null when they may.
	 *
	 * For an export that names no object AND reads its rows as the session
	 * caller with RBAC applied (the list export endpoint), so the row filter
	 * the list page uses decides which rows go in the file. On the `read`
	 * fallback (the schema declares no `export` key) a caller whose only
	 * matching read grant is a row grant (a rule with a `match` condition)
	 * is held: under the fallback `export` IS `read`, so the rows they may
	 * read are the rows they may export (REQ-EXP-003, design D-1). A declared
	 * `export` key keeps refusing such a caller, because the rows are filtered
	 * by `read`, not by `export` (design D-2). An enforced deny on `read`
	 * still refuses (design D-3).
	 *
	 * A path that reads its rows any other way (a scheduled run, a job acting
	 * as an owner without their session) asks {@see refusalForUid()} instead
	 * and keeps refusing row-grant holders.
	 *
	 * @param Schema|null $schema The schema being exported, when it resolves.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function refusalForFilteredList(?Schema $schema): ?ExportRefusedException;

	/**
	 * The refusal for a caller without a session, or null when the public may export.
	 *
	 * The public principal may export a schema only when its effective export
	 * grant names `public`: the `export` list when the schema declares one,
	 * otherwise the `read` list, the same fallback a signed-in caller gets. A
	 * schema with no such grant, or one whose authorization cannot be read,
	 * answers 401 `not-public`, so a visitor learns they need an account and
	 * not that the schema exists privately.
	 *
	 * @param Schema $schema The schema being exported.
	 *
	 * @return ExportRefusedException|null The refusal, or null when the public may export.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function refusalForAnonymous(Schema $schema): ?ExportRefusedException;

	/**
	 * Whether a principal sees every export run, or only their own.
	 *
	 * @param string $userId The principal reading the exports area.
	 *
	 * @return bool True when every run is in scope.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-exports-area-lists-the-runs
	 */
	public function seesEveryExportRun(string $userId): bool;

	/**
	 * The refusal for a named principal, or null when they may export.
	 *
	 * The scheduled runner and the whole-set job both act as an owner who is not
	 * the caller, so the uid is a parameter rather than a session read. A verb
	 * that only held on the interactive path would be the hidden-button control
	 * this change exists to replace.
	 *
	 * A named object is what a row grant (a rule with a `match` condition) is
	 * evaluated against. Without one, such a grant cannot be decided and
	 * refuses: a schema-level export of every row stays with the holders of an
	 * unconditional grant.
	 *
	 * @param Schema|null       $schema The schema being exported, when it resolves.
	 * @param string            $userId The principal the export runs as.
	 * @param ObjectEntity|null $object The one object the export is about, when there is one.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 * @spec openspec/changes/archive/2026-12-07-export-row-grants-for-a-named-object/specs/authorization-rbac/spec.md
	 */
	public function refusalForUid(?Schema $schema, string $userId, ?ObjectEntity $object = null): ?ExportRefusedException;
}//end interface
