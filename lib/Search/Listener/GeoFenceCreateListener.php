<?php

/**
 * OpenRegister listener: fire an event per geo-fence an object is created in
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Search\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceDeclaration;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceMatcher;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * On a new object, fires ObjectCreatedInGeoFenceEvent for every geo-fence
 * of its schema that lists `create` and contains the object's location.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceCreateListener implements IEventListener {
	/**
	 * Build the listener.
	 *
	 * @param SchemaMapperInterface $schemaMapper Finds the object's schema.
	 * @param GeoFenceDeclaration $declaration Reads the schema's geo-fences.
	 * @param GeoFenceMatcher $matcher Finds the geo-fences the object is in.
	 * @param LoggerInterface $logger Logs a schema whose declaration is invalid.
	 * @param IEventDispatcher $dispatcher Dispatches the geo-fence events.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly GeoFenceDeclaration $declaration,
		private readonly GeoFenceMatcher $matcher,
		private readonly LoggerInterface $logger,
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Handle an object-created event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — one schema lookup and an in-memory
	 * point-in-polygon test per geo-fence; it only dispatches events, and the
	 * webhook subscribers defer their own delivery.
	 *
	 * A quiet write fires no geo-fence event: the event only feeds webhooks and
	 * flows, which a quiet write must not reach, also when its create event is
	 * dispatched later from the deferred-event job.
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($this->isAudibleCreate(event: $event) === true) {
			$this->fireFor(object: $event->getObject());
		}
	}//end handle()

	/**
	 * Whether the event is an object create that a quiet write does not silence.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true ObjectCreatedEvent $event
	 */
	private function isAudibleCreate(Event $event): bool {
		return ($event instanceof ObjectCreatedEvent) === true
			&& (new QuietWrites())->silences(event: $event) === false;
	}//end isAudibleCreate()

	/**
	 * Fire one event per geo-fence of the object's schema that fires on create and contains it.
	 *
	 * @param ObjectEntity $object The created object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
	 */
	private function fireFor(ObjectEntity $object): void {
		$fences = $this->matcher->firing(fences: $this->declaredFences(object: $object), eventType: 'create');
		foreach ($this->matcher->matching(objectData: $object->getObject(), fences: $fences) as $fence) {
			$this->dispatcher->dispatchTyped(
				new ObjectCreatedInGeoFenceEvent(object: $object, geoFenceName: $fence->name, boundaryId: $fence->boundaryId)
			);
		}
	}//end fireFor()

	/**
	 * The geo-fences the object's schema declares; none when it declares none or an invalid set.
	 *
	 * @param ObjectEntity $object The created object.
	 *
	 * @return list<GeoFence>
	 */
	private function declaredFences(ObjectEntity $object): array {
		$configuration = $this->schemaConfiguration(object: $object);
		if (isset($configuration[GeoFenceDeclaration::CONFIG_KEY]) === false) {
			return [];
		}

		try {
			return $this->declaration->fromConfiguration($configuration);
		} catch (InvalidArgumentException $e) {
			$this->logger->warning(
				'OpenRegister: schema {schema} has an invalid geo-fence declaration: {message}',
				['schema' => (string)$object->getSchema(), 'message' => $e->getMessage()]
			);
			return [];
		}
	}//end declaredFences()

	/**
	 * The configuration of the object's schema, or null when it has none.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schemaConfiguration(ObjectEntity $object): ?array {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($schemaRef)->getConfiguration();
		} catch (\Throwable $e) {
			$this->logger->debug(
				'OpenRegister: geo-fences skipped, schema {schema} could not be read: {message}',
				['schema' => $schemaRef, 'message' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaConfiguration()
}//end class
