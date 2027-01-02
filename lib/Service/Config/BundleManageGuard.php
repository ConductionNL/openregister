<?php

/**
 * OpenRegister BundleManageGuard
 *
 * Refuses a shared bundle that would overwrite a register or schema the person
 * installing it may not manage, and a bundle that seeds objects unless an
 * administrator installs it. An install writes as the system, so the manage
 * right has to be judged here, against the person who asked for the install.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

/**
 * Judges the registers and schemas a bundle would overwrite, for the signed-in user.
 *
 * The manage right is the default-secure rule of Service\Rbac\SchemaManageGate:
 * administrators always, otherwise a member of a group the definition's
 * `authorization.manage` rule names; no rule means administrators only. It is
 * judged here rather than through that class because this component may not
 * reference Core directly (ADR-013); BundleManageGuardTest pins that both give
 * the same verdict.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class BundleManageGuard {

	/**
	 * Every bundle path ImportHandler writes objects from (components.objects,
	 * top-level objects, x-openregister.seedData.objects). A new seed bucket in
	 * the importer belongs here too.
	 *
	 * @var list<list<string>>
	 */
	public const SEED_OBJECT_PATHS = [
		['components', 'objects'],
		['objects'],
		['x-openregister', 'seedData', 'objects'],
	];

	/**
	 * Finds every existing register an identifier could name.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Finds every existing schema an identifier could name.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * The person installing.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Their groups and administrator status.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Finds every existing register an identifier could name.
	 * @param SchemaMapperInterface   $schemaMapper   Finds every existing schema an identifier could name.
	 * @param BundleManageCaller      $caller         The person installing: their session, groups and administrator status.
	 */
	public function __construct(RegisterMapperInterface $registerMapper, SchemaMapperInterface $schemaMapper, BundleManageCaller $caller) {
		$this->registerMapper = $registerMapper;
		$this->schemaMapper   = $schemaMapper;
		$this->userSession    = $caller->userSession;
		$this->groupManager   = $caller->groupManager;
	}//end __construct()

	/**
	 * Refuse the bundle when it names an existing register or schema the caller may not manage.
	 *
	 * New registers and schemas are not judged here: who may install at all is
	 * FederatedConfigAccess::canInstall(). A bundle that seeds objects (any of
	 * SEED_OBJECT_PATHS) is refused for a non-administrator. Administrators always pass.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the bundle would change a definition the caller may not manage.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function assertAllowed(array $bundle): void {
		$user = $this->userSession->getUser();
		if (AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user) === true) {
			return;
		}

		if ($this->mayOverwriteRegisters(bundle: $bundle, user: $user) === false) {
			throw new NotAuthorizedException(message: 'This bundle would change a register you may not manage');
		}

		if ($this->mayOverwriteSchemas(bundle: $bundle, user: $user) === false) {
			throw new NotAuthorizedException(message: 'This bundle would change a schema you may not manage');
		}

		// Seed objects are written as the system, with no RBAC, into registers
		// and schemas the importer resolves by several paths. Rather than chase
		// each path, a bundle that seeds objects is for administrators only
		// (CLI and app-install imports do not come through here).
		if ($this->carriesSeedObjects(bundle: $bundle) === true) {
			throw new NotAuthorizedException(message: 'Only an administrator may install a bundle that seeds objects');
		}
	}//end assertAllowed()

	/**
	 * Whether the caller may manage every existing register the bundle's register documents name.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 * @param IUser|null           $user   The caller, not an administrator.
	 *
	 * @return bool False at the first register the caller may not manage.
	 */
	private function mayOverwriteRegisters(array $bundle, ?IUser $user): bool {
		foreach ($this->identifiers(documents: ($bundle['components']['registers'] ?? [])) as $identifier) {
			if ($this->mayOverwriteRegister(identifier: $identifier, user: $user) === false) {
				return false;
			}
		}

		return true;
	}//end mayOverwriteRegisters()

	/**
	 * Whether the caller may manage every existing schema the bundle's schema documents name.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 * @param IUser|null           $user   The caller, not an administrator.
	 *
	 * @return bool False at the first schema the caller may not manage.
	 */
	private function mayOverwriteSchemas(array $bundle, ?IUser $user): bool {
		foreach ($this->identifiers(documents: ($bundle['components']['schemas'] ?? [])) as $identifier) {
			if ($this->mayOverwriteSchema(identifier: $identifier, user: $user) === false) {
				return false;
			}
		}

		return true;
	}//end mayOverwriteSchemas()

	/**
	 * Whether the caller may manage every register this identifier could name (true when there is none).
	 *
	 * @param string     $identifier The register slug or key from the bundle.
	 * @param IUser|null $user       The caller, not an administrator.
	 *
	 * @return bool False when one exists that the caller may not manage, or the lookup fails.
	 */
	private function mayOverwriteRegister(string $identifier, ?IUser $user): bool {
		try {
			// Every row the importer's register lookup could pick (uuid or slug
			// in any case, numeric id), across all organisations.
			$registers = $this->registerMapper->findAllByIdentifier(identifier: $identifier);
		} catch (Throwable $e) {
			return false;
		}

		foreach ($registers as $register) {
			if ($this->manageRuleAdmits(authorization: $register->getAuthorization(), user: $user) === false) {
				return false;
			}
		}

		return true;
	}//end mayOverwriteRegister()

	/**
	 * Whether the caller may manage every schema this identifier could name (true when there is none).
	 *
	 * @param string     $identifier The schema slug or key from the bundle.
	 * @param IUser|null $user       The caller, not an administrator.
	 *
	 * @return bool False when one exists that the caller may not manage, or the lookup fails.
	 */
	private function mayOverwriteSchema(string $identifier, ?IUser $user): bool {
		try {
			// Every row the importer's schema lookups could pick (uuid, numeric
			// id, current or former slug in any case), across all organisations.
			$schemas = $this->schemaMapper->findAllByIdentifier(identifier: $identifier);
		} catch (Throwable $e) {
			return false;
		}

		foreach ($schemas as $schema) {
			if ($this->manageRuleAdmits(authorization: $schema->getAuthorization(), user: $user) === false) {
				return false;
			}
		}

		return true;
	}//end mayOverwriteSchema()

	/**
	 * Whether a definition's `manage` rule names a group of the (non-administrator) caller.
	 *
	 * Default-secure: no rule, no session or unreadable groups refuse.
	 *
	 * @param array<string, mixed>|null $authorization The definition's authorization block.
	 * @param IUser|null                $user          The caller.
	 *
	 * @return bool True when the caller shares a group with the rule.
	 */
	private function manageRuleAdmits(?array $authorization, ?IUser $user): bool {
		if ($user === null) {
			return false;
		}

		$groups = $this->manageGroups(authorization: $authorization);
		if ($groups === []) {
			return false;
		}

		return array_intersect($groups, $this->userGroupIds(user: $user)) !== [];
	}//end manageRuleAdmits()

	/**
	 * The caller's group ids; none when they cannot be read (default-secure).
	 *
	 * @param IUser $user The caller.
	 *
	 * @return list<string> The group ids, or an empty list when the lookup fails.
	 */
	private function userGroupIds(IUser $user): array {
		try {
			return $this->groupManager->getUserGroupIds($user);
		} catch (Throwable $e) {
			return [];
		}
	}//end userGroupIds()

	/**
	 * The group names a definition's `manage` rule lists (plain names or `{group: name}` entries).
	 *
	 * @param array<string, mixed>|null $authorization The definition's authorization block.
	 *
	 * @return list<string> The group names; empty when there is no usable rule.
	 */
	private function manageGroups(?array $authorization): array {
		$rules = ($authorization['manage'] ?? null);
		if (is_array($rules) === false) {
			return [];
		}

		return array_values(array_filter(array_map(fn (mixed $entry): ?string => $this->groupOf(entry: $entry), $rules), 'is_string'));
	}//end manageGroups()

	/**
	 * The group a single `manage` rule entry names.
	 *
	 * @param mixed $entry A group name, or an array carrying `group`.
	 *
	 * @return string|null The group name, or null when the entry names none.
	 */
	private function groupOf(mixed $entry): ?string {
		if (is_array($entry) === true) {
			$entry = ($entry['group'] ?? null);
		}

		if (is_string($entry) === true) {
			return $entry;
		}

		return null;
	}//end groupOf()

	/**
	 * Whether the bundle holds objects in any bucket ImportHandler seeds from.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 *
	 * @return bool True when any seed bucket is a non-empty list.
	 */
	private function carriesSeedObjects(array $bundle): bool {
		foreach (self::SEED_OBJECT_PATHS as $path) {
			$value = $this->valueAt(bundle: $bundle, path: $path);
			if (is_array($value) === true && $value !== []) {
				return true;
			}
		}

		return false;
	}//end carriesSeedObjects()

	/**
	 * The value at a key path in the bundle, or null where the path leaves the arrays.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 * @param list<string>         $path   The keys, outermost first.
	 *
	 * @return mixed The value found, or null.
	 */
	private function valueAt(array $bundle, array $path): mixed {
		$value = $bundle;
		foreach ($path as $key) {
			if (is_array($value) === false) {
				return $value;
			}

			$value = ($value[$key] ?? null);
		}

		return $value;
	}//end valueAt()

	/**
	 * The identifiers of a bundle's register or schema documents: each `slug` and each string key.
	 *
	 * The importer reads the `slug` of a document and falls back to its key,
	 * so both are judged.
	 *
	 * @param mixed $documents The documents, keyed by slug or carrying a `slug`.
	 *
	 * @return list<string> The identifiers, without duplicates.
	 */
	private function identifiers(mixed $documents): array {
		if (is_array($documents) === false) {
			return [];
		}

		$identifiers = [];
		foreach ($documents as $key => $document) {
			array_push($identifiers, ...$this->documentIdentifiers(key: $key, document: $document));
		}

		return array_values(array_unique(array_filter($identifiers, static fn (string $id): bool => trim($id) !== '')));
	}//end identifiers()

	/**
	 * The identifiers one register or schema document carries: its `slug`, then its key when that is a string.
	 *
	 * @param int|string $key      The document's key in the bundle.
	 * @param mixed      $document The document.
	 *
	 * @return list<string> Zero, one or two identifiers.
	 */
	private function documentIdentifiers(int|string $key, mixed $document): array {
		$identifiers = [];
		if (is_array($document) === true && is_scalar($document['slug'] ?? null) === true) {
			$identifiers[] = (string)$document['slug'];
		}

		if (is_string($key) === true) {
			$identifiers[] = $key;
		}

		return $identifiers;
	}//end documentIdentifiers()
}//end class
