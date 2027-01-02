<?php

/**
 * OpenRegister IntegrationEntityCall
 *
 * What one read, update or delete of a linked thing is called with.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * One call on one linked thing of an object: the object, the linked thing's
 * id and, for an update, the payload.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationEntityCall {

	/**
	 * The update payload; empty for a read or a delete.
	 *
	 * @var array<string, mixed>
	 */
	private array $payload = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectRef $ref      The object.
	 * @param string    $entityId The linked thing's id.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		public readonly ObjectRef $ref,
		public readonly string $entityId,
	) {
	}//end __construct()

	/**
	 * The same call carrying an update payload.
	 *
	 * @param array<string, mixed> $payload The update payload.
	 *
	 * @return self A copy with the payload.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function withPayload(array $payload): self {
		$copy          = clone $this;
		$copy->payload = $payload;

		return $copy;
	}//end withPayload()

	/**
	 * The update payload.
	 *
	 * @return array<string, mixed> The payload; empty when none was given.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function payload(): array {
		return $this->payload;
	}//end payload()
}//end class
