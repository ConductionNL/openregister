<?php

/**
 * OpenRegister object integration provider calls
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\Integration\IntegrationCreateRequest;
use OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker;
use OCA\OpenRegister\Service\Integration\PaginatedResults;

/**
 * Asks an integration's provider about the guarded object.
 *
 * Every call keys on the object the guard resolved. A listing is normalised
 * into the `{items, total, nextCursor}` envelope, filtered by the timeline
 * visibility for timeline integrations and extended with the extra keys a
 * provider declares; a create runs once per Idempotency-Key.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
 */
final class ObjectIntegrationCalls {
	/**
	 * Calls the provider methods.
	 *
	 * @var IntegrationProviderInvoker
	 */
	private IntegrationProviderInvoker $invoker;

	/**
	 * Build the calls.
	 *
	 * @param ObjectIntegrationGuard       $guard       The guard that resolved the object.
	 * @param ObjectTimelineInterface      $visibility  Internal/public filter for the timeline leaves.
	 * @param IntegrationCreateIdempotency $idempotency Runs a create once per Idempotency-Key.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function __construct(
		private readonly ObjectIntegrationGuard $guard,
		private readonly ObjectTimelineInterface $visibility,
		private readonly IntegrationCreateIdempotency $idempotency,
	) {
		$this->invoker = new IntegrationProviderInvoker();
	}//end __construct()

	/**
	 * The empty listing, for an object that cannot carry integration links.
	 *
	 * @return array The empty envelope: no items, total 0, no next cursor.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function emptyListing(): array {
		return PaginatedResults::envelope([]);
	}//end emptyListing()

	/**
	 * List what the provider links to the guarded object.
	 *
	 * @param object                 $provider  The integration's provider.
	 * @param ObjectIntegrationRoute $route     The route of the action.
	 * @param array                  $filters   The query filters for the provider.
	 * @param mixed                  $requested The `visibility` the caller asked for.
	 *
	 * @return array The envelope, with the provider's declared extra keys.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function list(object $provider, ObjectIntegrationRoute $route, array $filters, mixed $requested): array {
		$rows = $this->invoker->list($provider, $this->guard->ref(route: $route), $filters);
		$envelope = PaginatedResults::envelope(
			$this->visible(integrationId: $route->integrationId, rows: $rows, requested: $requested)
		);
		if (($provider instanceof DeclaresListExtraKeys) === false) {
			return $envelope;
		}

		return array_merge(
			$envelope,
			PaginatedResults::extras(value: $rows, declared: $provider->listExtraKeys())
		);
	}//end list()

	/**
	 * One linked entity of the guarded object.
	 *
	 * @param object                 $provider The integration's provider.
	 * @param ObjectIntegrationRoute $route    The route of the action.
	 * @param string                 $entityId The linked entity.
	 *
	 * @return array The provider's answer.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function get(object $provider, ObjectIntegrationRoute $route, string $entityId): array {
		return $this->invoker->get($provider, $this->guard->ref(route: $route), $entityId);
	}//end get()

	/**
	 * Create a linked entity once per Idempotency-Key.
	 *
	 * @param object                 $provider The integration's provider.
	 * @param ObjectIntegrationRoute $route    The route of the action.
	 * @param array                  $payload  The entity to create.
	 * @param string                 $key      The Idempotency-Key header, empty when absent.
	 *
	 * @return array{answer: array, replayed: bool} The provider's answer and whether it was replayed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function create(object $provider, ObjectIntegrationRoute $route, array $payload, string $key): array {
		$object = $this->guard->ref(route: $route);
		$result = $this->idempotency->run(
			request: new IntegrationCreateRequest(
				key: $key,
				integrationId: $route->integrationId,
				object: $object,
				payload: $payload
			),
			create: fn (): array => $this->invoker->create($provider, $object, $payload)
		);

		return ['answer' => $result['answer'], 'replayed' => $result['replayed']];
	}//end create()

	/**
	 * Update a linked entity of the guarded object.
	 *
	 * @param object                 $provider The integration's provider.
	 * @param ObjectIntegrationRoute $route    The route of the action.
	 * @param string                 $entityId The linked entity.
	 * @param array                  $payload  The changes.
	 *
	 * @return array The provider's answer.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function update(object $provider, ObjectIntegrationRoute $route, string $entityId, array $payload): array {
		return $this->invoker->update($provider, $this->guard->ref(route: $route), $entityId, $payload);
	}//end update()

	/**
	 * Remove a linked entity of the guarded object.
	 *
	 * @param object                 $provider The integration's provider.
	 * @param ObjectIntegrationRoute $route    The route of the action.
	 * @param string                 $entityId The linked entity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-11
	 */
	public function delete(object $provider, ObjectIntegrationRoute $route, string $entityId): void {
		$this->invoker->delete($provider, $this->guard->ref(route: $route), $entityId);
	}//end delete()

	/**
	 * Keep the rows the caller may see: timeline integrations filter internal
	 * and public rows by the requested and effective visibility, any other
	 * integration returns its rows unchanged.
	 *
	 * @param string $integrationId The integration id.
	 * @param array  $rows          The provider's rows.
	 * @param mixed  $requested     The `visibility` the caller asked for.
	 *
	 * @return array The visible rows.
	 */
	private function visible(string $integrationId, array $rows, mixed $requested): array {
		if ($this->visibility->isTimelineIntegration(integrationId: $integrationId) === false) {
			return $rows;
		}

		if (is_string($requested) === false) {
			$requested = null;
		}

		return $this->visibility->filterRows(
			rows: $rows,
			filter: $this->visibility->effectiveFilter(object: $this->guard->object(), requested: $requested)
		);
	}//end visible()
}//end class
