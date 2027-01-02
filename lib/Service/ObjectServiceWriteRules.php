<?php

/**
 * Write rules on ObjectService
 *
 * System-owned, read-only and immutable checks, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\WriteConstraintCheck;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;

/**
 * Write rules on ObjectService.
 */
trait ObjectServiceWriteRules
{

    /**
     * The stored values a system-owned check compares an update against; null for a create.
     *
     * @param array $object The object data as sent.
     * @param array $write  The `uuid`, `isCreate` and optional `stored` row of this write.
     *
     * @return array|null The stored values, an empty array when none were found, or null for a create.
     *
     * @spec exclude Private step of enforceSystemOwned(); reads the baseline.
     */
    private function systemOwnedBaseline(array $object, array $write): ?array
    {
        if ($write['isCreate'] !== false) {
            return null;
        }

        return ($this->writeRuleBaseline(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null)) ?? []);
    }//end systemOwnedBaseline()

    /**
     * Refuse a write with system-owned violations; a write without any passes.
     *
     * @param array $violations The violations, each with a `message`.
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When there is at least one violation.
     *
     * @spec exclude Private step of enforceSystemOwned(); raises the refusal.
     */
    private static function refuseSystemOwnedViolations(array $violations): void
    {
        if ($violations === []) {
            return;
        }

        throw new WriteRuleRefusedException(
            message: implode(' ', array_column($violations, 'message')),
            violations: $violations
        );
    }//end refuseSystemOwnedViolations()

    /**
     * Ask the create permission, about the incoming data.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return void
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayCreate(SaveAccessRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'create',
            options: new PermissionCheckOptions(object: $request->incoming, register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end assertMayCreate()

    /**
     * Ask the update permission, about a stored row.
     *
     * @param ObjectEntity $stored The row the write lands on.
     * @param bool         $_rbac  Whether to apply RBAC checks.
     *
     * @return void
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayUpdate(ObjectEntity $stored, bool $_rbac): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'update',
            options: new PermissionCheckOptions(objectOwner: $stored->getOwner(), object: $stored),
            _rbac: $_rbac
        );
    }//end assertMayUpdate()

    /**
     * One refusal message per property whose geometry is not valid.
     *
     * @param array<string, string[]> $geometries The geometry errors, per property.
     *
     * @return string[]
     */
    private function geometryMessages(array $geometries): array
    {
        $messages = [];
        foreach ($geometries as $property => $errors) {
            $messages[] = sprintf("Property '%s' is not a valid geometry: %s.", $property, implode('; ', $errors));
        }

        return $messages;
    }//end geometryMessages()

    /**
     * Enforce JSON-Schema `readOnly: true` and `immutable: true` on the
     * UPDATE write path.
     *
     * Both rules need the same previously-stored record, so they share one
     * load here. They are not the same rule: `readOnly` refuses every value
     * that differs from what is stored, `immutable` accepts the first value
     * and refuses every later change.
     *
     * No-op on CREATE (uuid === null). `readOnly` is not enforced inside a
     * SystemOperationContext; `immutable` is. On UPDATE:
     *  1. Strip `@self` from the incoming payload (it is not a user-controllable
     *     business field — readOnly applies to schema properties, not metadata).
     *  2. Load the previously-stored business data via the magic mapper.
     *     `_rbac: false` is intentional here — readOnly enforcement is a
     *     schema-level invariant, not a permission check, and the actual write
     *     downstream still goes through the full RBAC pipeline.
     *  3. Delegate to {@see ValidateObject::validateReadOnlyConstraints()} for
     *     the per-property comparison.
     *  4. Throw a `ValidationException` carrying the violation list when any
     *     readOnly field was mutated.
     *
     * Wave-12 Fix 1. See `/tmp/wave11-or-engine-primitives.md` Section A.
     *
     * @param array       $object Incoming object payload (top-level keys = property names).
     * @param string|null $uuid   Object UUID — null indicates CREATE (no enforcement).
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When one or more readOnly or immutable properties were changed; it names each property and its rule.
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-operation-may-stamp-a-readonly-property
     */
    private function enforceReadOnlyOnUpdate(array $object, ?string $uuid, ?ObjectEntity $stored=null): void
    {
        $existingData = $this->writeRuleBaseline(object: $object, uuid: $uuid, stored: $stored);
        if ($existingData === null) {
            return;
        }

        // Strip @self from the incoming payload before comparing — the rules
        // are for business properties only.
        $candidate = array_diff_key($object, ['@self' => true]);

        $readOnly  = $this->readOnlyViolations(check: new WriteConstraintCheck(incoming: $candidate, stored: $existingData), uuid: $uuid);
        $immutable = $this->immutableViolations(candidate: $candidate, existingData: $existingData);
        if (array_merge($readOnly, $immutable) === []) {
            return;
        }

        $this->refuseWriteRuleViolations(uuid: $uuid, readOnly: $readOnly, immutable: $immutable);
    }//end enforceReadOnlyOnUpdate()

    /**
     * Log and refuse a write that breaks a read-only or immutable rule.
     *
     * @param string|null $uuid      The object being written
     * @param array       $readOnly  The read-only violations
     * @param array       $immutable The immutable violations
     *
     * @return void
     *
     * @throws WriteRuleRefusedException Always
     */
    private function refuseWriteRuleViolations(?string $uuid, array $readOnly, array $immutable): void
    {
        $this->logWriteRuleRefusal(uuid: $uuid, violations: array_merge($readOnly, $immutable));

        // ValidationException's `$errors` argument is typed `?ValidationError`
        // (Opis), not an arbitrary array; the violations ride on the subclass,
        // so an app reads which property broke which rule without the text.
        throw new WriteRuleRefusedException(
            message: $this->describeWriteRuleRefusal(readOnly: $readOnly, immutable: $immutable),
            violations: array_merge(
                self::ruleViolations(violations: $readOnly, rule: WriteRuleRefusedException::RULE_READ_ONLY),
                self::ruleViolations(violations: $immutable, rule: WriteRuleRefusedException::RULE_IMMUTABLE)
            )
        );
    }//end refuseWriteRuleViolations()

    /**
     * The stored data an update's write rules compare against, null when no rule applies.
     *
     * @param array       $object The incoming object.
     * @param string|null $uuid   The object uuid, null for a create.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array|null The stored business properties.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function writeRuleBaseline(array $object, ?string $uuid, ?ObjectEntity $stored=null): array|null
    {
        if ($uuid === null || $this->currentSchema === null) {
            return null;
        }

        return $this->storedDataForWriteRules(object: $object, uuid: $uuid, stored: $stored);
    }//end writeRuleBaseline()

    /**
     * The readOnly properties an update would change.
     *
     * A field an engine stamps on this object inside a {@see ReadOnlyStamp} is
     * not a violation; every other readOnly field still is.
     *
     * @param WriteConstraintCheck $check The incoming and the stored business properties.
     * @param string|null          $uuid  The object being updated.
     *
     * @return array The violations.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
     */
    private function readOnlyViolations(WriteConstraintCheck $check, ?string $uuid=null): array
    {
        // `readOnly` means a client may not write the field; a trusted system
        // operation is what stamps it, so it is not refused there. `immutable`
        // below still holds for everyone.
        if ((new SystemOperationContext())->isActive() === true) {
            return [];
        }

        $violations = $this->validateHandler->validateReadOnlyConstraints(
            check: $check,
            schema: $this->currentSchema
        );

        return $this->withoutStampedFields(violations: $violations, uuid: $uuid);
    }//end readOnlyViolations()

    /**
     * The immutable properties an update would change.
     *
     * `immutable: true` is checked here rather than in a second private
     * method so it reuses the record this one already loaded. Two methods
     * would mean two `find()` calls on every update, and the second would
     * eventually be the one somebody forgot to call.
     *
     * @param array $candidate    The incoming business properties.
     * @param array $existingData The stored business properties.
     *
     * @return array The violations.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function immutableViolations(array $candidate, array $existingData): array
    {
        return $this->validateHandler->validateImmutableConstraints(
            check: new WriteConstraintCheck(incoming: $candidate, stored: $existingData),
            schema: $this->currentSchema
        );
    }//end immutableViolations()

    /**
     * Log an update refused by readOnly or immutable rules.
     *
     * @param string $uuid       The object uuid.
     * @param array  $violations The readOnly violations, then the immutable ones.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logWriteRuleRefusal(string $uuid, array $violations): void
    {
        $this->logger->info(
            message: '[ObjectService] readOnly / immutable enforcement rejected UPDATE',
            context: [
                'file'       => __FILE__,
                'line'       => __LINE__,
                'uuid'       => $uuid,
                'schemaId'   => $this->currentSchema->getId(),
                'violations' => $violations,
            ]
        );
    }//end logWriteRuleRefusal()
}//end trait
