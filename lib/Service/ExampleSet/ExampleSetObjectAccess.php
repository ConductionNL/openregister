<?php

/**
 * OpenRegister ExampleSetObjectAccess
 *
 * Judges a stored or planned object: what the schema's validator says about it without writing it, who owns it and who it is handed to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * ExampleSetObjectAccess
 *
 * Judges a stored or planned object: what the schema's validator says about it without writing it, who owns it and who it is handed to.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetObjectAccess {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface      $container Hands out the validator.
	 * @param ExampleSetSchemaLookup  $lookup    Answers the schema id.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ExampleSetSchemaLookup $lookup,
	) {
	}//end __construct()

	/**
	 * Judges a stored or planned object: what the schema's validator says about it without writing it, who owns it and who it is handed to.
	 *
	 * The validator runs whether or not the schema has hard validation on,
	 * because a save only validates when it has.
	 *
	 * An account id in $plannedUsers passes a property of format `user`
	 * although the account does not exist yet; every other id is still
	 * asked of Nextcloud's user manager.
	 *
	 * @param RegisterSchemaRef $table The register slug and the schema slug.
	 * @param ObjectCheck       $check The object and the account ids the set creates before it writes objects.
	 *
	 * @return array<int, string> The refusals; empty when the schema accepts the object.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function refusalsFor(RegisterSchemaRef $table, ObjectCheck $check): array {
		// A draft declaration is the object's state, not its data (example-set-draft-objects).
		$draft = (new ExampleSetDraft())->split(data: $check->object);
		if ($draft['refusal'] !== '') {
			return [$draft['refusal']];
		}

		$schemaId = $this->lookup->schemaId(register: (string) $table->register, schema: (string) $table->schema);
		if ($schemaId === null) {
			return ['this instance has no schema "'.$table->schema.'" in a register "'.$table->register.'"'];
		}

		return $this->validationRefusals(
			schemaId: $schemaId,
			check: new ObjectCheck(object: $draft['data'], plannedUsers: $check->plannedUsers)
		);
	}//end refusalsFor()

	/**
	 * What the schema's validator refuses in one object's data; none when it passes.
	 *
	 * @param int         $schemaId The schema's id.
	 * @param ObjectCheck $check    The object's data, without its draft declaration, and the planned accounts.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function validationRefusals(int $schemaId, ObjectCheck $check): array {
		try {
			$validator = $this->container->get(ValidateObject::class);
			$result    = $validator->validateWithPlannedAccounts(
				object: $check->object,
				check: new PlannedAccountsCheck(schema: $schemaId, plannedUsers: $check->plannedUsers)
			);
			if ($result->isValid() === true) {
				return [];
			}

			return [$validator->generateErrorMessage(result: $result)];
		} catch (Throwable $e) {
			return ['the validator could not run: '.$e->getMessage()];
		}
	}//end validationRefusals()

	/**
	 * The owner of a stored object, or null when it cannot be read.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the object's id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function ownerOf(ObjectRef $ref): ?string {
		try {
			return $this->lookup->service()
				?->find(id: $ref->id, options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema), _rbac: false, _multitenancy: false)
				?->getOwner();
		} catch (Throwable) {
			return null;
		}
	}//end ownerOf()

	/**
	 * Hand a stored object to an account, as the system, through OpenRegister's audited ownership change.
	 *
	 * @param string $id    The object's id; OpenRegister finds its register and schema.
	 * @param string $owner The account.
	 *
	 * @return string '' when handed over, otherwise why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function assignOwner(string $id, string $owner): string {
		$service = $this->lookup->service();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		$reassignment = new OwnershipReassignment(newOwner: $owner, cascade: false);
		try {
			$outcome = $service->runAsSystem(
				fn () => $this->container->get(ObjectOwnershipService::class)->reassign(identifiers: [$id], reassignment: $reassignment)
			);
		} catch (Throwable $e) {
			return $e->getMessage();
		}

		return implode('; ', array_column((array) ($outcome['failed'] ?? []), 'reason'));
	}//end assignOwner()
}//end class
