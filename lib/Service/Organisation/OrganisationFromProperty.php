<?php

/**
 * OrganisationFromProperty: an object's organisation taken from one of its own values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-schema-can-derive-an-objects-organisation-from-a-property-req-oop-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\OrganisationFromPropertyException;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * Sets `@self.organisation` from the property the schema names.
 *
 * For a schema that declares `x-openregister-organisation`, the unit a record
 * NAMES is the unit its rights follow. There is deliberately no fallback to
 * the caller's active organisation: that fallback is exactly the disagreement
 * this change removes, so a value that cannot be honoured is refused instead
 * of quietly scoped somewhere else.
 *
 * An empty property is filled with the organisation the save would stamp
 * anyway, so the property and `@self.organisation` are equal after every save
 * from the very first one.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-schema-can-derive-an-objects-organisation-from-a-property-req-oop-001
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The refusals are built by named constructors on OrganisationFromPropertyException.
 */
class OrganisationFromProperty {

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Constructor.
	 *
	 * @param OrganisationServiceInterface $organisations Resolves an organisation and answers membership.
	 * @param IUserSession                 $userSession   The caller.
	 * @param IGroupManager|null           $groupManager  Answers whether the caller is an administrator.
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 */
	public function __construct(
		private readonly OrganisationServiceInterface $organisations,
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groupManager = null,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

	}//end __construct()

	/**
	 * Apply the schema's declaration to an object being saved.
	 *
	 * @param ObjectEntity         $object   The object being created or updated, its data already set.
	 * @param Schema|null          $schema   The object's schema.
	 * @param array<string, mixed> $selfData The `@self` block as the client sent it.
	 *
	 * @return void
	 *
	 * @throws OrganisationFromPropertyException When the property contradicts `@self`, names no organisation,
	 *                                           or names one the caller is not a member of.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-schema-can-derive-an-objects-organisation-from-a-property-req-oop-001
	 */
	public function apply(ObjectEntity $object, ?Schema $schema, array $selfData): void {
		$property = OrganisationAnnotation::propertyOf(schema: $schema);
		if ($property === null) {
			return;
		}

		$named = self::named(object: $object, property: $property);
		if ($named === null) {
			$this->fillEmptyProperty(object: $object, property: $property);
			return;
		}

		$this->assertNotContradicted(property: $property, named: $named, selfData: $selfData);
		$this->assertUsable(property: $property, organisation: $named);
		$object->setOrganisation($named);
	}//end apply()

	/**
	 * Refuse a write whose `@self` claims another organisation than the property names.
	 *
	 * @param string               $property The property that names the organisation.
	 * @param string               $named    The organisation the property names.
	 * @param array<string, mixed> $selfData The `@self` block as the client sent it.
	 *
	 * @return void
	 *
	 * @throws OrganisationFromPropertyException When `@self` claims a different organisation.
	 */
	private function assertNotContradicted(string $property, string $named, array $selfData): void {
		$claimed = self::contradictingClaim(selfData: $selfData, named: $named);
		if ($claimed !== null) {
			throw OrganisationFromPropertyException::contradiction(
				property: $property,
				organisation: $named,
				selfSubmission: $claimed
			);
		}
	}//end assertNotContradicted()

	/**
	 * The organisation `@self` claims when it is a different one than the property names.
	 *
	 * @param array<string, mixed> $selfData The `@self` block as the client sent it.
	 * @param string               $named    The organisation the property names.
	 *
	 * @return string|null The claimed organisation, or null when `@self` claims none or the same one.
	 */
	private static function contradictingClaim(array $selfData, string $named): ?string {
		$claimed = ($selfData['organisation'] ?? null);
		if (is_string($claimed) === false || $claimed === '' || $claimed === $named) {
			return null;
		}

		return $claimed;
	}//end contradictingClaim()

	/**
	 * Refuse an organisation that does not exist or that the caller may not give an object to.
	 *
	 * @param string $property     The property the schema names.
	 * @param string $organisation The organisation the property names.
	 *
	 * @return void
	 *
	 * @throws OrganisationFromPropertyException When the organisation is unknown or the caller is not a member.
	 */
	private function assertUsable(string $property, string $organisation): void {
		if ($this->organisations->findContextOrganisation($organisation) === null) {
			throw OrganisationFromPropertyException::unknown(property: $property, organisation: $organisation);
		}

		if ($this->mayActFor(organisation: $organisation) === false) {
			throw OrganisationFromPropertyException::notAMember(property: $property, organisation: $organisation);
		}
	}//end assertUsable()

	/**
	 * The organisation an object's property names, or null when it names none.
	 *
	 * @param ObjectEntity $object   The stored object.
	 * @param string       $property The property the schema names.
	 *
	 * @return string|null The organisation uuid, or null.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	public static function named(ObjectEntity $object, string $property): ?string {
		return self::organisationIn(value: ($object->getObject()[$property] ?? null));
	}//end named()

	/**
	 * The organisation a stored object's property names when it is not the one its rights follow.
	 *
	 * @param ObjectEntity $object   The stored object.
	 * @param string       $property The property the schema names.
	 *
	 * @return string|null The organisation the property names, or null when the two already agree.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	public static function disagreement(ObjectEntity $object, string $property): ?string {
		$named = self::named(object: $object, property: $property);
		if ($named === null || $named === $object->getOrganisation()) {
			return null;
		}

		return $named;
	}//end disagreement()

	/**
	 * Write the organisation the save stamps into an empty property, so the two agree.
	 *
	 * @param ObjectEntity $object   The object being saved.
	 * @param string       $property The property the schema names.
	 *
	 * @return void
	 */
	private function fillEmptyProperty(ObjectEntity $object, string $property): void {
		$stamped = $this->stampedOrganisation(object: $object);
		if ($stamped === null) {
			// Nothing would be stamped either, so there is nothing to agree with.
			return;
		}

		$data = $object->getObject();
		if (($data['id'] ?? null) === $object->getUuid()) {
			// The uuid getObject() injects as `id`: writing it back would store a key the object never had.
			unset($data['id']);
		}

		$data[$property] = $stamped;
		$object->setObject($data);
		$object->setOrganisation($stamped);
	}//end fillEmptyProperty()

	/**
	 * The organisation the save stamps: the object's own, else the one a new entity gets.
	 *
	 * @param ObjectEntity $object The object being saved.
	 *
	 * @return string|null The organisation uuid, or null when none would be stamped.
	 */
	private function stampedOrganisation(ObjectEntity $object): ?string {
		$stamped = $object->getOrganisation();
		if ($stamped === null || $stamped === '') {
			$stamped = $this->organisations->getOrganisationForNewEntity();
		}

		if ($stamped === '') {
			return null;
		}

		return $stamped;
	}//end stampedOrganisation()

	/**
	 * Whether the caller may give an object to this organisation.
	 *
	 * A trusted system caller may (an operation inside SystemOperationContext,
	 * or an occ/cron run without a user session), as may an administrator;
	 * anyone else only an organisation they are a member of. A sessionless
	 * web request (anonymous) is not trusted. A membership question that
	 * cannot be answered counts as "not a member", so the write is refused
	 * rather than scoped on a guess.
	 *
	 * @param string $organisation The organisation uuid.
	 *
	 * @return bool True when the caller may.
	 */
	private function mayActFor(string $organisation): bool {
		if ($this->isTrustedSystemCaller() === true || $this->callerIsAdmin() === true) {
			return true;
		}

		try {
			return $this->organisations->hasAccessToOrganisation($organisation);
		} catch (Throwable $e) {
			return false;
		}
	}//end mayActFor()

	/**
	 * Whether the save runs as the system rather than for a user.
	 *
	 * True inside SystemOperationContext (imports, seeders, `_rbac:false`
	 * system saves), and for a run without a user session on the command line
	 * (occ, cron). The same rule as MagicRbacHandler::isTrustedSystemCaller().
	 *
	 * @return bool True for a trusted system caller.
	 */
	private function isTrustedSystemCaller(): bool {
		if (($this->systemScope ?? new SystemOperationContext())->isActive() === true) {
			return true;
		}

		try {
			$user = $this->userSession->getUser();
		} catch (Throwable $e) {
			return false;
		}

		return $user === null && $this->isCommandLine() === true;
	}//end isTrustedSystemCaller()

	/**
	 * Whether PHP runs on the command line. A seam, so a test can read as a web request.
	 *
	 * @return bool True under the CLI SAPI.
	 */
	protected function isCommandLine(): bool {
		return PHP_SAPI === 'cli';
	}//end isCommandLine()

	/**
	 * Whether the caller is a Nextcloud administrator.
	 *
	 * @return bool True when they are.
	 */
	private function callerIsAdmin(): bool {
		if ($this->groupManager === null) {
			return false;
		}

		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return false;
			}

			return $this->groupManager->isAdmin($user->getUID());
		} catch (Throwable $e) {
			return false;
		}
	}//end callerIsAdmin()

	/**
	 * The organisation uuid a property value names: the value, or a reference's `uuid` or `id`.
	 *
	 * @param mixed $value The property's value.
	 *
	 * @return string|null The uuid, or null when the value names none.
	 */
	private static function organisationIn(mixed $value): ?string {
		$value = self::referencedValue(value: $value);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end organisationIn()

	/**
	 * A reference's `uuid`, else its `id`; any other value as it is.
	 *
	 * @param mixed $value The property's value.
	 *
	 * @return mixed The value that names the organisation.
	 */
	private static function referencedValue(mixed $value): mixed {
		if (is_object($value) === true) {
			$value = (array)$value;
		}

		if (is_array($value) === false) {
			return $value;
		}

		return ($value['uuid'] ?? $value['id'] ?? null);
	}//end referencedValue()
}//end class
