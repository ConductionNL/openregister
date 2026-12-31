<?php

/**
 * OpenRegister object relation graph services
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;

/**
 * The services of the relation graph routes: the walks, the export verb and the reads they authorise against.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationGraphServices {
	/**
	 * Bundle the services.
	 *
	 * @param RelationGraphServiceInterface $graphs         The bounded graph walk.
	 * @param ExportGuardInterface          $exportGate     The export verb, checked before the graph leaves.
	 * @param ObjectReadAccessInterface     $access         Resolves an object under the caller's own RBAC.
	 * @param ObjectTreeServiceInterface    $trees          The bounded walk along a schema's parent property.
	 * @param ReadPurposeGuardInterface     $purposeGuard   The doelbinding guard the object read runs, asked before a tree or a graph is answered.
	 * @param RegisterMapperInterface       $registerMapper Finds the register an object's purpose is declared on.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		public readonly RelationGraphServiceInterface $graphs,
		public readonly ExportGuardInterface $exportGate,
		public readonly ObjectReadAccessInterface $access,
		public readonly ObjectTreeServiceInterface $trees,
		public readonly ReadPurposeGuardInterface $purposeGuard,
		public readonly RegisterMapperInterface $registerMapper,
	) {
	}//end __construct()
}//end class
