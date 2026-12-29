<?php

/**
 * The reasons a register's opt-in share into Files is refused: a missing group, a schema grant with a condition, or multitenancy (#4473).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * The reasons a register's files may not be shared into Files: a missing group, a schema whose
 * authorisation the share would widen, or multitenancy.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
final class RegisterFilesShareRefusals {

	/**
	 * Judges a setting against the schemas' authorisation blocks and multitenancy.
	 *
	 * @var RegisterFilesSharePolicy
	 */
	private readonly RegisterFilesSharePolicy $policy;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas      Reads the register's schemas for their authorisation blocks.
	 * @param IAppConfig            $appConfig    Says whether multitenancy is on.
	 * @param IGroupManager         $groupManager Says whether the setting's group exists.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
	) {
		$this->policy = new RegisterFilesSharePolicy();
	}//end __construct()

	/**
	 * Why the setting may not be honoured: a missing group, or the policy's refusals.
	 *
	 * @param Register                                 $register The register.
	 * @param array{group: string, permission: string} $setting  The parsed setting.
	 *
	 * @return list<string>
	 */
	public function refusals(Register $register, array $setting): array {
		if ($this->groupManager->groupExists($setting['group']) === false) {
			return ['group ' . $setting['group'] . ' does not exist'];
		}

		return $this->policy->refusals(
			setting: $setting,
			schemas: $this->authorizationBlocks(register: $register),
			multitenancy: $this->isMultiTenancyEnabled()
		);
	}//end refusals()

	/**
	 * The authorization block of each of the register's schemas, by slug (or title, or id).
	 *
	 * @param Register $register The register.
	 *
	 * @return array<string, mixed>
	 */
	private function authorizationBlocks(Register $register): array {
		$blocks = [];
		$ids    = array_values(array_filter(array_map('strval', $register->getSchemas()), static fn (string $id): bool => $id !== ''));
		foreach ($this->schemas->findMultiple(ids: $ids, _rbac: false, _multitenancy: false) as $schema) {
			$label          = (string)($schema->getSlug() ?? $schema->getTitle() ?? $schema->getId());
			$blocks[$label] = $schema->getAuthorization();
		}

		return $blocks;
	}//end authorizationBlocks()

	/**
	 * Whether multitenancy is on (the same app setting the settings page writes).
	 *
	 * @return bool
	 */
	private function isMultiTenancyEnabled(): bool {
		$config = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'multitenancy', ''), true);
		return is_array($config) === true && ($config['enabled'] ?? false) === true;
	}//end isMultiTenancyEnabled()
}//end class
