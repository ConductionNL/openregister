<?php

/**
 * OpenRegister VersionsTarget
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftAccess;

/**
 * The object a versions route works on, its schema, and the signed-in caller who may read it.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsTarget {
	/**
	 * Name the object of a versions action.
	 *
	 * @param ObjectEntity $object The object the caller may read.
	 * @param Schema       $schema The object's schema.
	 * @param string       $caller The signed-in caller's uid.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly Schema $schema,
		public readonly string $caller,
	) {
	}//end __construct()

	/**
	 * The same object, schema and caller as the draft service takes them.
	 *
	 * @return DraftAccess
	 */
	public function access(): DraftAccess {
		return new DraftAccess(object: $this->object, schema: $this->schema, caller: $this->caller);
	}//end access()
}//end class
