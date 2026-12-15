<?php

/**
 * SchemaAnnotationGuardInterface: the annotation checks of SchemaMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * The annotations a save dropped, and whether unlinkable notification actions warn or are refused.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaAnnotationGuardInterface {

	/**
	 * The advisory annotations the last schema save logged and ignored, one entry per family.
	 *
	 * @return list<array{family: string, schema: string, messages: list<string>}> The ignored annotations.
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	public function discardedAnnotations(): array;

	/**
	 * From now on a notification url action that cannot be linked to only warns on save.
	 *
	 * @return bool Whether it already did.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function warnOnUnlinkableNotificationActions(): bool;

	/**
	 * From now on a notification url action that cannot be linked to refuses the save, as it does by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function refuseUnlinkableNotificationActions(): void;
}//end interface
