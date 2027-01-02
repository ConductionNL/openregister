<?php

/**
 * Object validation on ObjectService
 *
 * Validation and refusal checks, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Hinge\LensResolver;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftCaller;
use OCA\OpenRegister\Service\Object\DraftCallerRule;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCA\OpenRegister\Service\Object\NotSuppliedHandler;
use OCA\OpenRegister\Service\Object\RepeatingGroupValidator;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\CustomValidationException;
use Opis\JsonSchema\ValidationResult;
use OCA\OpenRegister\Service\Object\DraftSubject;
use TypeError;

/**
 * Object validation on ObjectService.
 */
trait ObjectServiceValidation
{

    /**
     * Refuse a write to a stored draft the caller cannot read.
     *
     * @param ObjectEntity $stored The stored row the caller's own lookup did not find.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the row is a draft kept from the caller.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
     */
    private function refuseSomebodyElsesDraft(ObjectEntity $stored): void
    {
        $user = $this->caller->userSession->getUser();
        $kept = (new DraftCallerRule())->keptFromCaller(
            subject: new DraftSubject(object: $stored, schema: $this->currentSchema),
            caller: new DraftCaller(
                userId: $user?->getUID(),
                isAdmin: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
            )
        );
        if ($kept === true) {
            throw new NotAuthorizedException(message: 'Only the person who started this draft can change it.');
        }
    }//end refuseSomebodyElsesDraft()

    /**
     * Validate an object when its schema has hard validation on, or when the write is a draft.
     *
     * A draft (decision 180) is validated whatever the hard-validation flag:
     * it may miss required properties, so `required` is excused, but a wrong
     * type, format or enum value is always refused.
     *
     * @param array       $object Object data to validate
     * @param string|null $uuid   The object's uuid on an update, null on a create
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws ValidationException If validation fails
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
     */
    private function validateObjectIfRequired(array $object, ?string $uuid=null, ?ObjectEntity $stored=null): void
    {
        $schema = $this->schemaToValidateAgainst();

        $draftPolicy = new DraftStatusPolicy();
        $existing    = $this->existingForDraftCheck(object: $object, uuid: $uuid, stored: $stored);
        $isDraft     = $draftPolicy->isDraftWrite(object: $object, existing: $existing);

        if ($schema->getHardValidation() !== true && $isDraft === false) {
            return;
        }

        $notSupplied = $this->excusedFromValidation(object: $object, schema: $schema, draftPolicy: $draftPolicy, isDraft: $isDraft);

        $stripped = $this->notSupplied()->stripForValidation(object: $object);
        $result   = $this->validateHandler->validateObject(object: $stripped, schema: $schema, notSupplied: $notSupplied);

        $this->refuseAnInvalidResult(result: $result);
    }//end validateObjectIfRequired()

    /**
     * The properties the validator excuses from the required rule.
     *
     * A property recorded as not supplied carries no value and is excused from
     * the required rule, so the validator sees neither the record nor the
     * properties it names. The record itself stays on the body that gets
     * stored, which is how it reads back.
     *
     * @param array             $object      The object being written
     * @param Schema            $schema      The schema validated against
     * @param DraftStatusPolicy $draftPolicy The draft policy the write is judged by
     * @param bool              $isDraft     Whether the write is a draft
     *
     * @return array The properties to excuse
     */
    private function excusedFromValidation(array $object, Schema $schema, DraftStatusPolicy $draftPolicy, bool $isDraft): array
    {
        $declared = $this->notSupplied()->declared(object: $object);
        if ($isDraft === false) {
            return $declared;
        }

        return array_merge($draftPolicy->requiredExcusals(schema: $schema), $declared);
    }//end excusedFromValidation()

    /**
     * The current schema, which validation needs.
     *
     * BUG-OBJ-4: guard against a null schema reaching the
     * ->getHardValidation() dereference (raw TypeError 500). Callers
     * should already have thrown the structured ValidationException in
     * saveObject(); this is a belt-and-suspenders 400 for any other path.
     *
     * @throws ValidationException When no schema was resolved.
     *
     * @return Schema The schema.
     */
    private function schemaToValidateAgainst(): Schema
    {
        if ($this->currentSchema === null) {
            throw new ValidationException(
                message: 'Schema could not be resolved for this object; provide a valid register/schema.'
            );
        }

        return $this->currentSchema;
    }//end schemaToValidateAgainst()

    /**
     * Throw the validator's own message and errors when the result is invalid.
     *
     * @param ValidationResult $result The validation result.
     *
     * @throws ValidationException When the result is invalid.
     *
     * @return void
     */
    private function refuseAnInvalidResult(ValidationResult $result): void
    {
        if ($result->isValid() === false) {
            $meaningfulMessage = $this->validateHandler->generateErrorMessage(result: $result);
            throw new ValidationException(message: $meaningfulMessage, errors: $result->error());
        }
    }//end refuseAnInvalidResult()

    /**
     * The current schema when it has explicit-reveal properties, else null.
     *
     * @return Schema|null The schema.
     */
    private function explicitRevealSchema(): ?Schema
    {
        if ($this->currentSchema === null || ExplicitRevealRules::explicitProperties(schema: $this->currentSchema) === []) {
            return null;
        }

        return $this->currentSchema;
    }//end explicitRevealSchema()

    /**
     * The repeating-group validator, constructed on first use.
     *
     * @return RepeatingGroupValidator The validator.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function repeatingGroups(): RepeatingGroupValidator
    {
        if ($this->repeatingGroupValidator === null) {
            $this->repeatingGroupValidator = new RepeatingGroupValidator();
        }

        return $this->repeatingGroupValidator;
    }//end repeatingGroups()

    /**
     * The recorded-incompleteness handler, constructed on first use.
     *
     * @return NotSuppliedHandler The handler.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function notSupplied(): NotSuppliedHandler
    {
        if ($this->notSuppliedHandler === null) {
            $this->notSuppliedHandler = new NotSuppliedHandler();
        }

        return $this->notSuppliedHandler;
    }//end notSupplied()

    /**
     * Build "Cannot <verb> property: a" or "Cannot <verb> properties: a, b".
     *
     * @param array<int,string> $properties The property names refused.
     * @param string            $verb       What the caller tried to do, for the message.
     *
     * @return string The sentence.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function describeRefusedProperties(array $properties, string $verb): string
    {
        $suffix = 'ies';
        if (count($properties) === 1) {
            $suffix = 'y';
        }

        return 'Cannot '.$verb.' propert'.$suffix.': '.implode(', ', $properties);
    }//end describeRefusedProperties()

    /**
     * Refuse a write that names a lens property.
     *
     * A lens holds the path, not the value: it is resolved on read against the
     * referenced record and stored nowhere. Accepting a value for one would
     * write a second copy of somebody else's field, which is the disagreement
     * the lens exists to end. The refusal names the property, because a client
     * that sent one cannot otherwise tell which of its fields is a lens.
     *
     * @param array $object Incoming object payload (top-level keys = property names).
     *
     * @return void
     *
     * @throws ValidationException When the payload names one or more lens properties.
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) LensResolver is a stateless helper over its arguments; there is nothing to inject.
     */
    private function enforceLensesAreReadOnly(array $object): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $named = LensResolver::refusedLensWrites(schema: $this->currentSchema, object: $object);
        if ($named === []) {
            return;
        }

        $this->logRefusedLensWrite(named: $named);

        throw new ValidationException(
            message: $this->describeRefusedProperties(properties: $named, verb: 'write lens')
                .'. A lens reads a referenced record and is never stored.'
        );
    }//end enforceLensesAreReadOnly()

    /**
     * Handle validation exceptions
     *
     * @param ValidationException|CustomValidationException $exception The exception to handle
     *
     * @return \OCP\AppFramework\Http\JSONResponse JSON error response
     *
     * @deprecated
     *
     * @spec exclude Deprecated one-line delegation to ValidateObject::handleValidationException(); error-shaping plumbing.
     */
    #[\Override]
    public function handleValidationException(
        ValidationException|CustomValidationException $exception
    ): \OCP\AppFramework\Http\JSONResponse {
        return $this->validateHandler->handleValidationException($exception);
    }//end handleValidationException()
}//end trait
