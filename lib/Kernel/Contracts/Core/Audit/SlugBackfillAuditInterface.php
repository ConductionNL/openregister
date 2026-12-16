<?php

/**
 * SlugBackfillAuditInterface: Records a slug backfill and summarises its changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;

/**
 * Records a slug backfill and summarises its changes.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface SlugBackfillAuditInterface
{

	/**
	 * The most changes one slug backfill entry lists; the rest is in the log.
	 *
	 * Owned here, by the port, because the slug backfill (Core) splits its log
	 * lines by the same number the entry is capped at.
	 *
	 * @var int
	 */
	public const SLUG_BACKFILL_MAX_CHANGES = 1000;

	/**
	 * Create one immutable, hash-chained audit record for a slug backfill run.
	 *
	 * The backfill (`occ openregister:backfill-slugs`) writes the slug column directly: no per-object version and no
	 * per-object audit row. This single entry per run keeps the change
	 * reconstructable: it lists the objects whose slug changed with the old and
	 * the new value (bounded, see slugBackfillSummary()). Hangs on the register and schema, not on an object, like
	 * {@see recordExport()}.
	 *
	 * The run mode is always `fill`: a set slug is never rewritten.
	 *
	 * @param SlugBackfill $backfill Every slug the run wrote (the entry keeps the first 1,000), the run's counters,
	 *                               and the register and schema.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern, as recordExport.
	 */
	public function recordSlugBackfill(SlugBackfill $backfill): AuditTrail;

	/**
	 * What a slug backfill entry stores: the counters and a bounded change list.
	 *
	 * The entry is hash-chained and cannot be edited afterwards, and the slugs
	 * come from the schema's `objectSlugField`, which can be a name. So only the
	 * first {@see SLUG_BACKFILL_MAX_CHANGES} changes are kept, each reduced to
	 * uuid, old and new slug, next to the total count; the caller logs the full
	 * list.
	 *
	 * @param SlugBackfill $backfill The slugs the run wrote and its counters.
	 * @param string       $mode     The run mode, `fill`.
	 *
	 * @return array<string, mixed> The result summary of the entry.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	public function slugBackfillSummary(SlugBackfill $backfill, string $mode): array;

}//end interface
