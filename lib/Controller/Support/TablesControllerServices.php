<?php

/**
 * OpenRegister tables controller services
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolvers;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The services of the tables API.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-8
 */
final class TablesControllerServices {
	/**
	 * The shared register-scoped schema resolver.
	 *
	 * Built here rather than injected: it is a stateless collaborator over the
	 * register and schema mappers this bundle holds, so constructing it directly
	 * keeps every unit test, all of which mock those two mappers, exercising the
	 * REAL resolution path instead of a mock of the very thing under test.
	 *
	 * @var RegisterScopedSchemaResolverInterface
	 */
	public readonly RegisterScopedSchemaResolverInterface $scopedSchemaResolver;

	/**
	 * Bundle the services.
	 *
	 * @param MagicMapperInterface    $magicMapper    Magic mapper for table operations
	 * @param RegisterMapperInterface $registerMapper Register mapper
	 * @param SchemaMapperInterface   $schemaMapper   Schema mapper
	 * @param IUserSession            $userSession    Current user session
	 * @param IGroupManager           $groupManager   Group manager for the admin check
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-8
	 */
	public function __construct(
		public readonly MagicMapperInterface $magicMapper,
		public readonly RegisterMapperInterface $registerMapper,
		public readonly SchemaMapperInterface $schemaMapper,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		$this->scopedSchemaResolver = RegisterScopedSchemaResolvers::over(
			registerMapper: $registerMapper,
			schemaMapper: $schemaMapper
		);
	}//end __construct()

	/**
	 * Whether the current user is a Nextcloud administrator.
	 *
	 * Table sync changes database table structure, so it is admin-only.
	 *
	 * @return bool True if a user is signed in and belongs to the admin group.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-8
	 */
	public function isAdministrator(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin($user->getUID());
	}//end isAdministrator()
}//end class
