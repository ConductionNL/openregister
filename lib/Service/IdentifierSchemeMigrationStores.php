<?php

/**
 * IdentifierSchemeMigrationStores — the runs, the schemas and the objects an identifier scheme migration reads and writes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\IdentifierSchemeRunMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Where an identifier scheme migration keeps its runs and finds its schema and objects.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeMigrationStores {

	/**
	 * Constructor.
	 *
	 * @param IdentifierSchemeRunMapper $runs    The runs and their progress.
	 * @param SchemaMapperInterface     $schemas The schema whose property is migrated.
	 * @param ObjectOperationsInterface $objects Reads and saves the objects.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function __construct(
		public readonly IdentifierSchemeRunMapper $runs,
		public readonly SchemaMapperInterface $schemas,
		public readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()
}//end class
