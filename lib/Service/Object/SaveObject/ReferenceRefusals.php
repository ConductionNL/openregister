<?php

/**
 * The refusals a reference check raises: a cycle of saves, or a reference to nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/reference-existence-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\CircularReferenceException;
use OCA\OpenRegister\Exception\ReferenceCycle;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Builds the 422 refusals {@see ReferenceExistence} throws, so the check itself only decides.
 *
 * @spec openspec/specs/reference-existence-validation/spec.md
 */
final class ReferenceRefusals {

	/**
	 * The refusal of a reference that closes a cycle of saves.
	 *
	 * @param ReferenceCheck       $check The reference.
	 * @param array<SaveCallFrame> $cycle The save frames of the cycle.
	 *
	 * @return CircularReferenceException
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function circular(ReferenceCheck $check, array $cycle): CircularReferenceException {
		return new CircularReferenceException(
			referenceCycle: new ReferenceCycle(
				referencedUuid: $check->uuid,
				targetSchemaSlug: $check->schemaRef,
				cycle: array_map(self::frameTrace(...), $cycle)
			),
			code: 422
		);
	}//end circular()

	/**
	 * The refusal of a reference already found to point at nothing in this request.
	 *
	 * @param ReferenceCheck $check The reference.
	 *
	 * @return ReferenceValidationException
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function broken(ReferenceCheck $check): ReferenceValidationException {
		return new ReferenceValidationException(
			reference: new BrokenReference(
				propertyName: $check->propertyName,
				referencedUuid: $check->uuid,
				targetSchemaSlug: $check->schemaRef,
				targetRegister: $check->register
			),
			code: 422
		);
	}//end broken()

	/**
	 * The refusal of a reference the store just answered has no object.
	 *
	 * @param ReferenceCheck        $check The reference.
	 * @param DoesNotExistException $cause The store's answer.
	 *
	 * @return ReferenceValidationException
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function missing(ReferenceCheck $check, DoesNotExistException $cause): ReferenceValidationException {
		return new ReferenceValidationException(
			reference: new BrokenReference(
				propertyName: $check->propertyName,
				referencedUuid: $check->uuid,
				targetSchemaSlug: $check->targetSchemaSlug,
				targetRegister: $check->register
			),
			code: 422,
			previous: $cause
		);
	}//end missing()

	/**
	 * One frame of a cycle, as the refusal reports it.
	 *
	 * @param SaveCallFrame $frame The frame.
	 *
	 * @return array{schema: string, uuid: string, register: string|null}
	 */
	private static function frameTrace(SaveCallFrame $frame): array {
		return ['schema' => $frame->schemaSlug, 'uuid' => $frame->uuid, 'register' => $frame->register];
	}//end frameTrace()
}//end class
