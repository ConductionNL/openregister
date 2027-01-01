<?php

/**
 * DeletedDestructionSteps — the destruction record and preview of a soft-deleted object.
 *
 * Scopes and records a permanent destruction before the row is deleted, shapes the destruction
 * preview (scope, window, clocks) and reads back the readable destruction records of one object.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use JsonSerializable;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCA\OpenRegister\Service\Deletion\DestructionActionInterface;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The destruction record steps of the deleted controller.
 */
final class DeletedDestructionSteps {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The purge of one stored row: its schema, its recovery window and the caller's `force` waiver.
	 *
	 * @param ObjectEntity $object The full stored row.
	 * @param boolean      $force  Whether the caller waives the open recovery window.
	 *
	 * @return PurgeRequest The purge to judge and perform.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function purgeRequestFor(ObjectEntity $object, bool $force): PurgeRequest {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		return new PurgeRequest(
			object: $object,
			schema: $schema,
			window: $this->services->store->deletion->window->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema)),
			force: $force
		);
	}//end purgeRequestFor()

	/**
	 * Destroy the declared scope of a purge and write its destruction record.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return array<string, mixed> The destruction record.
	 *
	 * @throws DestructionRefusedException When the scope cannot be honoured or the record not written.
	 */
	public function scopeAndRecordDestruction(PurgeRequest $purge): array {
		$destruction = $this->services->store->deletion->destruction;
		$scopeReport = $destruction->scope->destroy(object: $purge->object, schema: $purge->schema);

		return $destruction->recorder->recordDestruction(
			command: new RecordDestructionCommand(
				object: $purge->object,
				scope: $scopeReport,
				rule: 'destroy-right-granted',
				context: [
					'deletionWindow' => $purge->window?->toArray(),
					'windowWaived' => ($purge->force === true),
				]
			)
		);
	}//end scopeAndRecordDestruction()

	/**
	 * The destruction preview of a row the caller may destroy: the scope, the window and both clocks.
	 *
	 * @param ObjectEntity $object The stored row.
	 * @param mixed        $schema Its schema, as the authorizer resolved it.
	 *
	 * @return JSONResponse The preview.
	 */
	public function destructionPreviewResponse(ObjectEntity $object, mixed $schema): JSONResponse {
		$deletion = $this->services->store->deletion;
		$window = $deletion->window->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema));

		return new JSONResponse(
			data: [
				'objectUuid' => (string)$object->getUuid(),
				'preview' => $deletion->destruction->scope->preview(object: $object, schema: $schema),
				'deletionWindow' => $window?->toArray(),
				'clocks' => $deletion->clock->clocksFor(object: $object),
			]
		);
	}//end destructionPreviewResponse()

	/**
	 * The destruction records of one object the caller may read.
	 *
	 * @param string $id The UUID of the destroyed object.
	 *
	 * @return array<int, AuditRecordInterface> The readable records, newest first.
	 */
	public function destructionRecords(string $id): array {
		return $this->services->access->authorizer->readableDestructionRecords(
			records: $this->services->store->auditTrailMapper->findObjectActions(
				objectUuid: $id,
				options: new ActionLookupOptions(actions: [DestructionActionInterface::DESTRUCTION_ACTION])
			)
		);
	}//end destructionRecords()

	/**
	 * The destruction-record body: the object, the count and the serialised records.
	 *
	 * @param string                           $id      The UUID of the destroyed object.
	 * @param array<int, AuditRecordInterface> $records The readable records.
	 *
	 * @return array{objectUuid: string, total: int, results: array<int, array<string, mixed>>} The body.
	 */
	public function destructionListing(string $id, array $records): array {
		return [
			'objectUuid' => $id,
			'total' => count($records),
			'results' => array_map(
				static fn (AuditRecordInterface $record): array => self::serialisedRecord(record: $record),
				$records
			),
		];
	}//end destructionListing()

	/**
	 * One destruction record as JSON; a record that cannot serialise itself answers empty.
	 *
	 * @param AuditRecordInterface $record The audit record.
	 *
	 * @return array<string, mixed> The record's JSON form.
	 */
	private static function serialisedRecord(AuditRecordInterface $record): array {
		if ($record instanceof JsonSerializable === false) {
			return [];
		}

		$json = $record->jsonSerialize();
		if (is_array($json) === true) {
			return $json;
		}

		return [];
	}//end serialisedRecord()
}//end class
