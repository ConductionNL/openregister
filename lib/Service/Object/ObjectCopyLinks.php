<?php

/**
 * OpenRegister ObjectCopyLinks
 *
 * The object copied, its new copy and the object service the links are taken over with.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * One copy whose links {@see CopyObject} takes over: the source, the copy, and the
 * object service used under the caller's own rights.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
final class ObjectCopyLinks {
	/**
	 * Constructor.
	 *
	 * @param ObjectEntity              $source  The object copied.
	 * @param ObjectEntity              $copy    The new object.
	 * @param ObjectOperationsInterface $objects The object service, used under the caller's rights.
	 */
	public function __construct(
		public readonly ObjectEntity $source,
		public readonly ObjectEntity $copy,
		public readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The objects that refer to the source, as `getObjectUsedBy` returns them, up to the copy's referrer cap.
	 *
	 * @return array<string, mixed> The `used` answer, rows under `results`.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function referrers(): array {
		return $this->objects->getObjectUsedBy(
			objectId: (string) $this->source->getUuid(),
			query: ['_limit' => CopyObject::MAX_REFERRERS],
			_rbac: true,
			_multitenancy: true
		);
	}//end referrers()

	/**
	 * The outcome and reason of one link, which follow its id and title.
	 *
	 * @param string|null $reason Why it was skipped; null when copied.
	 *
	 * @return array{outcome: string, reason: string|null}
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function verdict(?string $reason): array {
		$outcome = CopyObject::SKIPPED;
		if ($reason === null) {
			$outcome = CopyObject::COPIED;
		}

		return ['outcome' => $outcome, 'reason' => $reason];
	}//end verdict()
}//end class
