<?php

/**
 * IntegrationProviderCalls — what the per-object integrations API asks of a provider.
 *
 * Lists, reads, creates, updates and deletes a linked thing through the
 * resolved provider. A list is answered as the canonical envelope, filtered
 * for the caller; a create runs once per Idempotency-Key.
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
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-19
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\Integration\IntegrationCreateRequest;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker;
use OCA\OpenRegister\Service\Integration\PaginatedResults;

/**
 * Provider calls of the per-object integrations API.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationProviderCalls {

	/**
	 * Calls the provider's methods.
	 *
	 * @var IntegrationProviderInvoker
	 */
	private readonly IntegrationProviderInvoker $invoker;

	/**
	 * Constructor.
	 *
	 * @param ObjectTimelineInterface      $visibility  Internal/public filter for the timeline leaves.
	 * @param IntegrationCreateIdempotency $idempotency Runs a create once per Idempotency-Key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly ObjectTimelineInterface $visibility,
		private readonly IntegrationCreateIdempotency $idempotency,
	) {
		$this->invoker = new IntegrationProviderInvoker();
	}//end __construct()

	/**
	 * The canonical list envelope with no items.
	 *
	 * @return array<string, mixed> The `{items, total, nextCursor}` envelope of an empty list.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function emptyList(): array {
		return PaginatedResults::envelope([]);
	}//end emptyList()

	/**
	 * What a provider listed for the object, filtered for the caller, as the canonical envelope.
	 *
	 * A provider that declares extra top-level keys of its answer
	 * ({@see DeclaresListExtraKeys}) gets exactly those passed through,
	 * unchanged, next to the envelope; every other key is dropped.
	 *
	 * `$call` holds `ref` (the object listed for), `integrationId` (the leaf being listed), `filters` (the
	 * request's filter and pagination params), `object` (the resolved object, for the timeline filter) and
	 * `requested` (the `visibility` query parameter when it is a string).
	 *
	 * @param IntegrationProvider  $provider The provider that lists them.
	 * @param array<string, mixed> $call     The object, the leaf, the filters, the resolved object and the visibility.
	 *
	 * @psalm-param array{ref: ObjectRef, integrationId: string, filters: array<string, mixed>, object: ObjectEntity|null, requested: string|null} $call
	 *
	 * @return array<string, mixed> The `{items, total, nextCursor}` envelope, plus any declared extra keys.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-an-integration-may-declare-extra-top-level-keys-of-its-list-answer
	 */
	public function list(IntegrationProvider $provider, array $call): array {
		$rows     = $this->invoker->list($provider, $call['ref'], $call['filters']);
		$viewer   = ['integrationId' => $call['integrationId'], 'object' => $call['object'], 'requested' => $call['requested']];
		$envelope = PaginatedResults::envelope($this->withTimelineVisibility(rows: $rows, viewer: $viewer));

		return array_merge($envelope, $this->declaredExtras(provider: $provider, rows: $rows));
	}//end list()

	/**
	 * The extra top-level keys a provider declares for its list answer, taken from that answer.
	 *
	 * @param IntegrationProvider $provider The provider that listed the rows.
	 * @param array<mixed>        $rows     The provider's list answer.
	 *
	 * @return array<string, mixed> The declared keys present in the answer; empty when the provider declares none.
	 */
	private function declaredExtras(IntegrationProvider $provider, array $rows): array {
		if (($provider instanceof DeclaresListExtraKeys) === false) {
			return [];
		}

		return PaginatedResults::extras(value: $rows, declared: $provider->listExtraKeys());
	}//end declaredExtras()

	/**
	 * Keep a timeline leaf's rows on the side of the counter the caller belongs on.
	 *
	 * Only the leaves that render timeline entries are filtered: every other
	 * leaf answers exactly as before. A caller without `update` on the object
	 * gets the public rows whatever it asked for, so dropping the query
	 * parameter is not a way around the flag.
	 *
	 * @param array<int,mixed>                                                                $rows   The rows the provider returned.
	 * @param array{integrationId: string, object: ObjectEntity|null, requested: string|null} $viewer The leaf being listed, the
	 *                                                                                                resolved object and the
	 *                                                                                                requested visibility.
	 *
	 * @return array<int,mixed> The rows the caller may see.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	private function withTimelineVisibility(array $rows, array $viewer): array {
		if ($this->visibility->isTimelineIntegration(integrationId: $viewer['integrationId']) === false) {
			return $rows;
		}

		return $this->visibility->filterRows(
			rows: $rows,
			filter: $this->visibility->effectiveFilter(object: $viewer['object'], requested: $viewer['requested'])
		);
	}//end withTimelineVisibility()

	/**
	 * Fetch one linked thing.
	 *
	 * @param IntegrationProvider $provider The resolved provider.
	 * @param ObjectRef $ref      The object.
	 * @param string    $entityId Linked-thing id.
	 *
	 * @return array<mixed> The provider's answer.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function get(IntegrationProvider $provider, ObjectRef $ref, string $entityId): array {
		return $this->invoker->get($provider, $ref, $entityId);
	}//end get()

	/**
	 * Update one linked thing.
	 *
	 * @param IntegrationProvider $provider The resolved provider.
	 * @param ObjectRef            $ref      The object.
	 * @param string               $entityId Linked-thing id.
	 * @param array<string, mixed> $payload  The update payload.
	 *
	 * @return array<mixed> The provider's answer.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function update(IntegrationProvider $provider, ObjectRef $ref, string $entityId, array $payload): array {
		return $this->invoker->update($provider, $ref, $entityId, $payload);
	}//end update()

	/**
	 * Delete one linked thing.
	 *
	 * @param IntegrationProvider $provider The resolved provider.
	 * @param ObjectRef $ref      The object.
	 * @param string    $entityId Linked-thing id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function delete(IntegrationProvider $provider, ObjectRef $ref, string $entityId): void {
		$this->invoker->delete($provider, $ref, $entityId);
	}//end delete()

	/**
	 * Run the provider's create once per Idempotency-Key: a repeated key gets the remembered answer.
	 *
	 * @param IntegrationProvider                                                     $provider The resolved provider.
	 * @param array{integrationId: string, ref: ObjectRef, payload: array, key: string} $call     The integration, the object,
	 *                                                                                           the create payload and the
	 *                                                                                           Idempotency-Key (empty when
	 *                                                                                           none was sent).
	 *
	 * @return array{answer: array<mixed>, replayed: bool} The answer, and whether it was a remembered one.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function create(IntegrationProvider $provider, array $call): array {
		$request = new IntegrationCreateRequest(
			key: $call['key'],
			integrationId: $call['integrationId'],
			object: $call['ref'],
			payload: $call['payload']
		);

		return $this->idempotency->run(
			request: $request,
			create: fn (): array => $this->invoker->create($provider, $request->object, $request->payload)
		);
	}//end create()
}//end class
