<?php

/**
 * Records user-facing reads in the AVG processing log: one object, or a list grouped by register and schema.
 *
 * A failing processing log never breaks the read: it is logged at debug and skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Service\ProcessingRead;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Hands ReadHistoryService's reads to the processing log.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
 */
final class ProcessingReadRecorder {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the processing log on use.
	 * @param LoggerInterface    $logger    Logs a skipped or partial registration.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record one object's read.
	 *
	 * @param ObjectEntity $object The object read.
	 * @param string       $action The processing action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	public function record(ObjectEntity $object, string $action): void {
		try {
			$service = $this->container->get(ProcessingReadLogInterface::class);
			$service->recordRead(object: $object, read: new ProcessingRead(action: $action));
			$service->flush();
		} catch (\Throwable $e) {
			$this->skipped(what: 'read', error: $e);
		}
	}//end record()

	/**
	 * Record a list read, one entry per register and schema.
	 *
	 * @param array<int, mixed>  $objects The rows listed: entities or rendered arrays.
	 * @param ProcessingListRead $read    The query parameters and the action of the read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	public function recordList(array $objects, ProcessingListRead $read): void {
		$groups = $this->groupedByTable(objects: $objects);
		if ($groups === []) {
			return;
		}

		try {
			$service = $this->container->get(ProcessingReadLogInterface::class);
			foreach ($groups as $group) {
				$service->recordReadList(objects: $group, read: new ProcessingRead(action: $read->action, query: $read->query));
			}

			$service->flush();
		} catch (\Throwable $e) {
			$this->skipped(what: 'list read', error: $e);
		}
	}//end recordList()

	/**
	 * The listed rows as ObjectEntities grouped per register and schema; rows
	 * that cannot be attributed are counted and reported, not dropped silently.
	 *
	 * @param array<int|string, mixed> $objects The listed objects: ObjectEntity or rendered arrays.
	 *
	 * @return array<string, list<ObjectEntity>> The groups, keyed `register|schema`.
	 */
	private function groupedByTable(array $objects): array {
		$groups = [];
		$unattributed = 0;
		foreach ($objects as $row) {
			$object = $this->listedObject(row: $row);
			if ($object === null) {
				$unattributed++;
				continue;
			}

			$groups[$object->getRegister() . '|' . $object->getSchema()][] = $object;
		}

		$this->reportUnattributed(rows: $unattributed, listed: count($objects));

		return $groups;
	}//end groupedByTable()

	/**
	 * Log that a registration was skipped because the processing log failed.
	 *
	 * @param string     $what  Which read: `read` or `list read`.
	 * @param \Throwable $error What the log threw.
	 *
	 * @return void
	 */
	private function skipped(string $what, \Throwable $error): void {
		$this->logger->debug(
			message: '[AVG] processing-log '.$what.' hook skipped',
			context: ['exception' => $error->getMessage()]
		);
	}//end skipped()

	/**
	 * Warn about listed rows that carry no uuid, register and schema, and so were not logged.
	 *
	 * @param int $rows   The rows left out.
	 * @param int $listed The rows listed.
	 *
	 * @return void
	 */
	private function reportUnattributed(int $rows, int $listed): void {
		if ($rows > 0) {
			$this->logger->warning(
				message: '[AVG] list read rows without uuid, register and schema were not processing-logged',
				context: ['rows' => $rows, 'of' => $listed]
			);
		}
	}//end reportUnattributed()

	/**
	 * A listed row as an ObjectEntity, or null when it cannot be attributed.
	 *
	 * @param mixed $row An ObjectEntity, or a rendered object array with an `@self` block.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function listedObject(mixed $row): ?ObjectEntity {
		if ($row instanceof ObjectEntity) {
			return $row;
		}

		$self = $this->selfBlockOf(row: $row);
		if ($this->isAttributable(self: $self) === false) {
			return null;
		}

		return $this->objectFromRendered(row: $row, self: $self);
	}//end listedObject()

	/**
	 * The `@self` block of a rendered row, or an empty block.
	 *
	 * @param mixed $row A listed row.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function selfBlockOf(mixed $row): array {
		$self = [];
		if (is_array($row) === true && is_array($row['@self'] ?? null) === true) {
			$self = $row['@self'];
		}

		return $self;
	}//end selfBlockOf()

	/**
	 * Whether a `@self` block names a uuid (or id), a register and a schema.
	 *
	 * @param array<string, mixed> $self The `@self` block.
	 *
	 * @return bool
	 */
	private function isAttributable(array $self): bool {
		$uuid = ($self['uuid'] ?? $self['id'] ?? null);
		if (is_scalar($uuid) === false || is_scalar($self['register'] ?? null) === false || is_scalar($self['schema'] ?? null) === false) {
			return false;
		}

		return true;
	}//end isAttributable()

	/**
	 * A rendered row as an ObjectEntity: its `@self` identity and organisation, and its data.
	 *
	 * @param array<string, mixed> $row  The rendered row.
	 * @param array<string, mixed> $self Its attributable `@self` block.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectFromRendered(array $row, array $self): ObjectEntity {
		$data = $row;
		unset($data['@self']);

		$object = new ObjectEntity();
		$object->setUuid((string)($self['uuid'] ?? $self['id'] ?? null));
		$object->setRegister((string)$self['register']);
		$object->setSchema((string)$self['schema']);
		if (is_scalar($self['organisation'] ?? null) === true) {
			$object->setOrganisation((string)$self['organisation']);
		}

		$object->setObject($data);
		return $object;
	}//end objectFromRendered()
}//end class
