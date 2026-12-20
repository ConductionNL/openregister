<?php

/**
 * OwnerObjectRead — reads the object an owned webhook event names, as its owner.
 *
 * What a webhook owned by a person may deliver: only what that person may see
 * (webhooks-for-owners, D-5).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-see
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads an object with the owner's rights, so an owned webhook delivers only what its owner may see.
 *
 * Split out of {@see OwnedWebhookView}.
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-see
 */
class OwnerObjectRead {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the object operations lazily, out of WebhookService's construction.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The object as the owner reads it, or null when the owner may not read it.
	 *
	 * @param IUser                $owner   The owner.
	 * @param string               $uuid    The object uuid.
	 * @param array<string, mixed> $payload The event payload, for its register and schema.
	 *
	 * @return array<string, mixed>|null The serialised object, or null.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-see
	 */
	public function read(IUser $owner, string $uuid, array $payload): ?array {
		try {
			$objects = $this->container->get(ObjectOperationsInterface::class);
			$read    = $objects->runAs(
				$owner,
				static fn () => $objects->find(
					id: $uuid,
					options: new ObjectFindOptions(register: ($payload['register'] ?? null), schema: ($payload['schema'] ?? null), audit: false),
					_rbac: true,
					_multitenancy: true
				)
			);
		} catch (Throwable $e) {
			$read = null;
		}

		if ($read === null) {
			return null;
		}

		return $read->jsonSerialize();
	}//end read()
}//end class
