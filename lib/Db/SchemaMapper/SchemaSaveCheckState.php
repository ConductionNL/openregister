<?php

/**
 * OpenRegister SchemaSaveCheckState
 *
 * What the declaration checks of a schema save read and write while SchemaMapper saves a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/annotation-validation-surfacing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;

/**
 * What the declaration checks of a schema save read and write.
 *
 * One instance lives as long as its SchemaMapper. A save starts a fresh list of
 * discarded annotations, an update shows the checks the stored row, and an import
 * switches unlinkable notification actions from a refusal to a warning.
 *
 * @spec openspec/specs/annotation-validation-surfacing/spec.md
 */
final class SchemaSaveCheckState {

	/**
	 * Whether a notification url action that cannot be linked to only warns on save.
	 *
	 * @var bool
	 */
	public bool $warnUnlinkable = false;

	/**
	 * The advisory annotations the last schema save ignored, or null before any save.
	 *
	 * @var DiscardedAnnotations|null
	 */
	public ?DiscardedAnnotations $discarded = null;

	/**
	 * The stored row of the schema an update is checking, or null outside an update.
	 *
	 * @var Schema|null
	 */
	public ?Schema $stored = null;

	/**
	 * The checks other areas contribute, once collected.
	 *
	 * @var array<int, SchemaDeclarationCheckInterface>|null
	 */
	public ?array $contributed = null;

	/**
	 * Start the list of ignored annotations for a new save, dropping the previous save's.
	 *
	 * @return DiscardedAnnotations The new, empty list.
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	public function startSave(): DiscardedAnnotations {
		$this->discarded = new DiscardedAnnotations();

		return $this->discarded;
	}//end startSave()

	/**
	 * Switch unlinkable notification actions to a warning, saying whether they already were.
	 *
	 * @return bool Whether they only warned before this call.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function warnFromNow(): bool {
		$previous = $this->warnUnlinkable;
		$this->warnUnlinkable = true;

		return $previous;
	}//end warnFromNow()
}//end class
