<?php

/**
 * What an integration create sent under an Idempotency-Key is: the key, the integration, the object and the payload.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * One integration create as {@see IntegrationCreateIdempotency} judges it.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationCreateRequest {
	/**
	 * Constructor.
	 *
	 * @param string               $key           The Idempotency-Key header, as sent.
	 * @param string               $integrationId The integration the create is for.
	 * @param ObjectRef            $object        The object the linked thing is created on.
	 * @param array<string, mixed> $payload       The create's payload.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $integrationId,
		public readonly ObjectRef $object,
		public readonly array $payload,
	) {
	}//end __construct()

	/**
	 * What the key is scoped to: the integration and the object.
	 *
	 * @return string The scope.
	 */
	public function scope(): string {
		return 'integration:' . $this->integrationId . ':' . $this->object->register . '/' . $this->object->schema . '/' . $this->object->id;
	}//end scope()
}//end class
