<?php

/**
 * OpenRegister ExampleSetValidation
 *
 * What the schema's validator says about an example-set object, without writing it.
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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Asks the schema's validator about an example-set object, without writing it.
 *
 * Split out of ExampleSetStore (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
final class ExampleSetValidation {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetSchemaReads $schemas   Finds the schema's id.
	 * @param ContainerInterface    $container Hands out ObjectValidatorInterface.
	 */
	public function __construct(
		private readonly ExampleSetSchemaReads $schemas,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * What the schema's validator says about an object, without writing it.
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

		$schemaId = $this->schemas->schemaId(register: (string) $table->register, schema: (string) $table->schema);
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
			$validator = $this->container->get(ObjectValidatorInterface::class);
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
}//end class
