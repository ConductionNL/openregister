<?php

/**
 * OpenRegister OwnedObjectReader
 *
 * Reads the object an event names as the owner of a webhook sees it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Finds an object as a given user, with RBAC and multitenancy on, and answers null when they may not read it.
 */
class OwnedObjectReader {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Where the object operations come from, resolved on use.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The object the event names, as the owner sees it.
	 *
	 * @param IUser                $owner  The webhook's owner.
	 * @param array<string, mixed> $target The object: `id`, and the `register` and `schema` the event carries.
	 *
	 * @return mixed The object, or null when the owner cannot read it or the read failed.
	 */
	public function read(IUser $owner, array $target): mixed {
		try {
			$objects = $this->container->get(ObjectOperationsInterface::class);

			$options = $this->options(target: $target);

			return $objects->runAs($owner, fn () => $objects->find(id: (string)$target['id'], options: $options, _rbac: true, _multitenancy: true));
		} catch (Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * The find options for a target: its register and schema, without an audit entry.
	 *
	 * @param array<string, mixed> $target The object.
	 *
	 * @return ObjectFindOptions
	 */
	private function options(array $target): ObjectFindOptions {
		return new ObjectFindOptions(register: ($target['register'] ?? null), schema: ($target['schema'] ?? null), audit: false);
	}//end options()
}//end class
