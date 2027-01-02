<?php

/**
 * Sampled validation on ObjectService
 *
 * Sample validation and context lookups, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectValidationVerdict;
use OCA\OpenRegister\Service\Object\SampleValidationErrors;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\CustomValidationException;

/**
 * Sampled validation on ObjectService.
 */
trait ObjectServiceSamples
{

    /**
     * Look up an object by ID or UUID: in the register and schema context when
     * both are set (routes to magic tables for better performance), else
     * without that context.
     *
     * @param string|int $identifier The object's ID or UUID.
     *
     * @return ObjectEntity The object.
     */
    private function findInCurrentContext(string|int $identifier): ObjectEntity
    {
        if ($this->currentRegister !== null && $this->currentSchema !== null) {
            return $this->objectMapper->find(
                identifier: $identifier,
                register: $this->currentRegister,
                schema: $this->currentSchema
            );
        }

        return $this->objectMapper->find($identifier);
    }//end findInCurrentContext()

    /**
     * Whether a sample record would be accepted, without saving it.
     *
     * Runs what a save runs before it writes: the save defaults, the declared
     * bounds, the schema validation (when the schema validates hard, or the
     * sample is a draft), the read-only and lens rules, and then every
     * {@see ObjectSaveCheck} (coded values, concept shapes, dependent
     * values). Writes nothing and dispatches no object event. With an id the
     * sample is merged onto that stored object and checked as an update.
     *
     * The service's current register, schema and object are restored after,
     * so a validate call leaves no state behind.
     *
     * @param array                  $object   The sample record.
     * @param Register|string|int    $register The register (id, uuid or slug).
     * @param Schema|string|int      $schema   The schema (id, uuid or slug).
     * @param string|null            $id       The object the sample updates, or null for a create.
     *
     * @return ObjectValidationVerdict The verdict, one error per refused property.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object to update does not exist.
     *
     * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
     */
    #[\Override]
    public function validateObject(
        array $object,
        Register | string | int $register,
        Schema | string | int $schema,
        ?string $id=null
    ): ObjectValidationVerdict {
        $previous = [$this->currentRegister, $this->currentSchema, $this->currentSchemaRef, $this->currentObject];
        try {
            $this->setRegister(register: $register);
            $this->setSchema(schema: $schema);
            return $this->sampleVerdict(object: $object, existing: $this->sampleTarget(id: $id));
        } finally {
            [$this->currentRegister, $this->currentSchema, $this->currentSchemaRef, $this->currentObject] = $previous;
        }
    }//end validateObject()

    /**
     * The stored object a sample updates, or null for a create.
     *
     * @param string|null $id The object's id, uuid or slug.
     *
     * @return ObjectEntity|null
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When it does not exist.
     */
    private function sampleTarget(?string $id): ?ObjectEntity
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->objectMapper->find(
            $id,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            _rbac: false,
            _multitenancy: false
        );
    }//end sampleTarget()

    /**
     * The verdict on a sample against the current register and schema.
     *
     * @param array             $object   The sample.
     * @param ObjectEntity|null $existing The stored object on an update.
     *
     * @return ObjectValidationVerdict
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SampleValidationErrors is a stateless helper over its arguments; there is nothing to inject.
     */
    private function sampleVerdict(array $object, ?ObjectEntity $existing): ObjectValidationVerdict
    {
        $data = $object;
        if ($existing !== null) {
            $data = array_merge($existing->getObject(), $object);
        }

        [$data, $errors] = $this->preparedSample(data: $data, existing: $existing);
        $errors = array_merge($errors, $this->sampleSchemaViolations(data: $data, existing: $existing));

        return new ObjectValidationVerdict(errors: $errors);
    }//end sampleVerdict()

    /**
     * The sample as the save path would prepare it, and the errors that preparation refused with.
     *
     * @param array             $data     The sample merged over the stored object.
     * @param ObjectEntity|null $existing The stored object on an update.
     *
     * @return array{0: array, 1: array} The prepared (or unchanged) data and its errors.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SampleValidationErrors is a stateless helper over its arguments; there is nothing to inject.
     */
    private function preparedSample(array $data, ?ObjectEntity $existing): array
    {
        try {
            $data = $this->prepareObjectForSave(
                object: $data,
                write: ['uuid' => $existing?->getUuid(), 'isCreate' => $existing === null]
            );
        } catch (ValidationException $refused) {
            return [$data, SampleValidationErrors::fromValidation(exception: $refused)];
        } catch (CustomValidationException $refused) {
            return [$data, SampleValidationErrors::fromCustom(exception: $refused)];
        }

        return [$data, []];
    }//end preparedSample()
}//end trait
