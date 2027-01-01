<?php

/**
 * OpenRegister FlowRunMigrationController services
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

use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuardInterface;
use OCP\IUserSession;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationTarget;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;

/**
 * The collaborators of FlowRunMigrationController, wired by DI autowiring.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowRunMigrationControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param FlowRunMapperInterface $mapper The run store.
	 * @param IUserSession $userSession Who is asking.
	 * @param FlowRunnableGuardInterface $guard Whether the caller may run this flow at all.
	 * @param ?FlowRunMigrationServiceInterface $migrations Moves runs onto another version. Nullable;
	 *                                                     absent, the endpoints report the surface unavailable rather than migrating unvalidated.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function __construct(
		public readonly FlowRunMapperInterface $mapper,
		public readonly IUserSession $userSession,
		public readonly FlowRunnableGuardInterface $guard,
		public readonly ?FlowRunMigrationServiceInterface $migrations = null,
	) {
	}//end __construct()

	/**
	 * The flow a run belongs to.
	 *
	 * @param string $uuid The run uuid.
	 *
	 * @return string|null The flow id, or null when there is no such run.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function flowIdOfRun(string $uuid): ?string {
		try {
			return (string)$this->mapper->findByUuid($uuid)->getFlowId();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end flowIdOfRun()

	/**
	 * The version one run moves to, with the request's reason, as sent, and node mapping.
	 *
	 * @param IRequest $request  The request.
	 * @param string   $actorUid Who moves the run.
	 *
	 * @return FlowRunMigrationTarget The target.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function migrationTarget(IRequest $request, string $actorUid): FlowRunMigrationTarget {
		return new FlowRunMigrationTarget(
			targetVersion: (int)$request->getParam('targetVersion', 0),
			reason: (string)$request->getParam('reason', ''),
			actor: $actorUid,
			mapping: self::nodeMapping(request: $request)
		);
	}//end migrationTarget()

	/**
	 * The version a whole version's runs move to; the reason is trimmed, as the bulk move requires one.
	 *
	 * @param IRequest $request  The request.
	 * @param string   $actorUid Who moves the runs.
	 *
	 * @return FlowRunMigrationTarget The target.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function versionMigrationTarget(IRequest $request, string $actorUid): FlowRunMigrationTarget {
		return new FlowRunMigrationTarget(
			targetVersion: (int)$request->getParam('targetVersion', 0),
			reason: trim((string)$request->getParam('reason', '')),
			actor: $actorUid,
			mapping: self::nodeMapping(request: $request)
		);
	}//end versionMigrationTarget()

	/**
	 * The node mapping the body sends; an empty map when it sends none or not a map.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array The mapping.
	 */
	private static function nodeMapping(IRequest $request): array {
		$mapping = $request->getParam('mapping', []);
		if (is_array($mapping) === true) {
			return $mapping;
		}

		return [];
	}//end nodeMapping()
}//end class
