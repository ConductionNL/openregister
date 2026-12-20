<?php

/**
 * The save-time rules of a register: defaults and the authorization block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;
use OCA\OpenRegister\Service\Rbac\GrantDeclaration;
use OCA\OpenRegister\Service\Rbac\RbacChecks;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use Symfony\Component\Uid\Uuid;

/**
 * What RegisterMapper checks and fills in before a register is written.
 *
 * Its clean() gives a register its uuid, slug, version and source and refuses an
 * authorization block that contradicts itself. The action-step author check
 * lives in RegisterActionStepGuard.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class RegisterWriteRules {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection    $db              The connection the rule validators read.
	 * @param IEventDispatcher $eventDispatcher The dispatcher the permission catalogue is collected through.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}//end __construct()

	/**
	 * Ensures that a register object has a UUID and a slug.
	 *
	 * @param Register $register The register object to clean
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	public function clean(Register $register): void {
		// Check if UUID is set, if not, generate a new one.
		if ($register->getUuid() === null) {
			$register->setUuid((string)Uuid::v4());
		}

		// Ensure the object has a slug.
		if (empty($register->getSlug()) === true) {
			$register->setSlug($this->slugFromTitle(title: $register->getTitle()));
		}

		$this->applyVersionAndSourceDefaults(register: $register);

		$this->validateAuthorizationDeny(register: $register);
	}//end clean()

	/**
	 * A slug from a register title: lowercased, anything but a-z, 0-9 and dashes
	 * turned into a dash, runs of dashes collapsed, and no dash at either end.
	 *
	 * @param string|null $title The title, or null for the word "register".
	 *
	 * @return string
	 */
	private function slugFromTitle(string|null $title): string {
		// Convert to lowercase and replace spaces with dashes.
		$slug = strtolower(trim($title ?? 'register'));
		// Assuming title is used for slug.
		// Remove special characters.
		$slug = preg_replace('/[^a-z0-9-]/', '-', $slug);
		// Remove multiple dashes.
		$slug = preg_replace('/-+/', '-', $slug);
		// Remove leading/trailing dashes.
		return trim($slug, '-');
	}//end slugFromTitle()

	/**
	 * Give a register without a version 0.0.1, and one without a source 'internal'.
	 *
	 * @param Register $register The register.
	 *
	 * @return void
	 */
	private function applyVersionAndSourceDefaults(Register $register): void {
		// Ensure the object has a version.
		if ($register->getVersion() === null) {
			$register->setVersion('0.0.1');
		}

		// Ensure the object has a source set to 'internal' by default.
		if ($register->getSource() === null || $register->getSource() === '') {
			$register->setSource('internal');
		}
	}//end applyVersionAndSourceDefaults()

	/**
	 * Refuse an authorization block whose deny contradicts its own grants.
	 *
	 * The register is where `manage` lives, so this is the level the
	 * orphaned-administration refusal actually bites at: a register whose
	 * `manage` verb has been denied to the last principal holding it can no
	 * longer have its own access rules edited, and is recoverable only from the
	 * database.
	 *
	 * @param Register $register Register to validate.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\AuthorizationBlockException When the block contradicts itself.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function validateAuthorizationDeny(Register $register): void {
		$authorization = $register->getAuthorization();
		$roleDefinitions = $this->roleDefinitionsOf(register: $register);

		if ($this->isEmptyAuthorization(authorization: $authorization) === true && $roleDefinitions === null) {
			return;
		}

		$subject = $this->authorizationSubject(register: $register);

		// The catalogue check runs FIRST, and it is the only one that reads the
		// register's ROLE definitions: a role's `actions` array is where an
		// unknown verb used to survive longest. It matched nothing, so it
		// granted nothing, and the role read as correctly configured in every
		// screen that showed it.
		AccessDeclarationValidators::permissionCatalogue(eventDispatcher: $this->eventDispatcher)->assertGrantable(
			declaration: new GrantDeclaration(authorization: $authorization, roleDefinitions: $roleDefinitions, subject: $subject)
		);

		if ($this->isEmptyAuthorization(authorization: $authorization) === true) {
			return;
		}

		$this->assertRulesStorable(register: $register, subject: $subject);
	}//end validateAuthorizationDeny()

	/**
	 * Refuse a non-empty authorization whose conditions, rule keys or deny rules cannot be stored.
	 *
	 * @param Register $register The register being saved.
	 * @param string   $subject  How the register is named in a refusal.
	 *
	 * @return void
	 *
	 * @throws ValidationException When a rule cannot be stored.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacChecks and AccessDeclarationValidators are the validator factories; there is nothing to inject.
	 */
	private function assertRulesStorable(Register $register, string $subject): void {
		RbacChecks::metadataConditions(db: $this->db)->assertRegisterSavable(register: $register, subject: $subject);
		RbacChecks::unknownRuleKeys(db: $this->db)->assertRegisterSavable(register: $register, subject: $subject);

		AccessDeclarationValidators::denyValidator()->assertStorable(
			authorization: $register->getAuthorization(),
			subject: $subject
		);
	}//end assertRulesStorable()

	/**
	 * The role definitions the register's configuration declares, or null when it declares none.
	 *
	 * @param Register $register The register.
	 *
	 * @return mixed The `roles` entry of the configuration, or null.
	 */
	private function roleDefinitionsOf(Register $register): mixed {
		$configuration = $register->getConfiguration();
		return ($configuration['roles'] ?? null);
	}//end roleDefinitionsOf()

	/**
	 * Whether an authorization block is missing: not an array, or an empty one.
	 *
	 * @param mixed $authorization The block as stored.
	 *
	 * @return bool
	 */
	private function isEmptyAuthorization(mixed $authorization): bool {
		return is_array($authorization) === false || $authorization === [];
	}//end isEmptyAuthorization()

	/**
	 * How a refusal names the register: by slug, else title, else empty.
	 *
	 * @param Register $register The register.
	 *
	 * @return string
	 */
	private function authorizationSubject(Register $register): string {
		return sprintf('the register "%s"', (string)($register->getSlug() ?? $register->getTitle() ?? ''));
	}//end authorizationSubject()
}//end class
