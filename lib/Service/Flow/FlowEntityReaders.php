<?php

/**
 * Asks other apps for their entity readers and answers entity reads with them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * The registered entity readers, collected once per request.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class FlowEntityReaders {

	/**
	 * The shape of an entity type: an app id, a dot, an entity name.
	 */
	public const TYPE_PATTERN = '/^[a-z][a-z0-9_]*\.[A-Za-z][A-Za-z0-9_-]*$/';

	/**
	 * The accepted readers, or null before they were collected.
	 *
	 * @var array<string, callable>|null
	 */
	private ?array $readers = null;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $events The dispatcher the contributing apps listen on.
	 * @param LoggerInterface  $logger Records refused contributions and failing readers.
	 */
	public function __construct(
		private readonly IEventDispatcher $events,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The entity types a flow can read.
	 *
	 * @return array<int, string> The types, sorted.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function types(): array {
		$types = array_keys($this->readers());
		sort($types);

		return $types;
	}//end types()

	/**
	 * Read one entity's state.
	 *
	 * @param FlowEntityReadRequest $request The entity type, the reference and the run's actor.
	 *
	 * @return array|null The state, or null when the reader knows no such entity.
	 *
	 * @throws UnexpectedValueException When no app reads this entity type.
	 * @throws RuntimeException         When the reader fails or answers something that is not a state.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function read(FlowEntityReadRequest $request): ?array {
		$reader = $this->readerFor(entityType: $request->entityType);

		try {
			$state = $reader($request);
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('Reading %s "%s" failed: %s', $request->entityType, $request->reference, $e->getMessage()), 0, $e);
		}

		if ($state !== null && is_array($state) === false) {
			throw new RuntimeException(sprintf('The reader of %s answered %s instead of a state or null.', $request->entityType, get_debug_type($state)));
		}

		return $state;
	}//end read()

	/**
	 * The reader an app registered for an entity type.
	 *
	 * @param string $entityType The entity type, like "integriq.source".
	 *
	 * @return callable The reader.
	 *
	 * @throws UnexpectedValueException When no app reads the type.
	 */
	private function readerFor(string $entityType): callable {
		$reader = ($this->readers()[$entityType] ?? null);
		if ($reader !== null) {
			return $reader;
		}

		$known = implode(', ', $this->types());
		if ($known === '') {
			$known = 'none';
		}

		throw new UnexpectedValueException(sprintf('No app reads entities of type "%s". Known types: %s.', $entityType, $known));
	}//end readerFor()

	/**
	 * The accepted readers, collected on first use.
	 *
	 * @return array<string, callable> Entity type => reader.
	 */
	private function readers(): array {
		if ($this->readers === null) {
			$this->readers = $this->accepted(contributed: $this->contributed());
		}

		return $this->readers;
	}//end readers()

	/**
	 * The contributed readers whose entity types are well-formed.
	 *
	 * @param array<string, callable> $contributed Entity type => reader.
	 *
	 * @return array<string, callable> The accepted readers.
	 */
	private function accepted(array $contributed): array {
		$accepted = [];
		foreach ($contributed as $type => $reader) {
			if (preg_match(self::TYPE_PATTERN, (string)$type) !== 1) {
				$this->logger->warning(
					message: '[FlowEntityReaders] Refused an entity reader: its type is not "<app>.<entity>".',
					context: ['file' => __FILE__, 'line' => __LINE__, 'entityType' => (string)$type]
				);
				continue;
			}

			$accepted[(string)$type] = $reader;
		}

		return $accepted;
	}//end accepted()

	/**
	 * What the listening apps contribute; nothing when a listener fails.
	 *
	 * @return array<string, callable> Entity type => reader.
	 */
	private function contributed(): array {
		$event = new RegisterFlowEntityReadersEvent();
		try {
			$this->events->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowEntityReaders] Could not collect entity readers: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		return $event->getReaders();
	}//end contributed()
}//end class
