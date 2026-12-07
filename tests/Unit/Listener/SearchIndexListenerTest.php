<?php

/**
 * SearchIndexListener keeps the index row of an object current and never fails a save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\SearchIndexListener;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Upsert on create and update, remove on delete, nothing while the index is off.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexListenerTest extends TestCase {

	private SearchIndexStore&MockObject $store;

	private SearchIndexState&MockObject $state;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->store  = $this->createMock(SearchIndexStore::class);
		$this->state  = $this->createMock(SearchIndexState::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->store->method('supported')->willReturn(true);
	}

	private function listener(bool $enabled): SearchIndexListener {
		$this->state->method('enabled')->willReturn($enabled);

		return new SearchIndexListener(store: $this->store, state: $this->state, logger: $this->logger);
	}

	private function object(array $values = ['onderwerp' => 'Geluidsoverlast']): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('0b7c6a2e-0000-4000-8000-000000000001');
		$object->setRegister('5');
		$object->setSchema('12');
		$object->setName('Klacht');
		$object->setObject($values);

		return $object;
	}

	/**
	 * A created and an updated object get their row written with their text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testCreateAndUpdateUpsertTheRow(): void {
		$this->store->expects($this->exactly(2))->method('upsert')
			->with(
				'0b7c6a2e-0000-4000-8000-000000000001',
				5,
				12,
				$this->callback(static fn (string $text): bool => str_starts_with($text, "Klacht\n") && str_ends_with($text, "\nGeluidsoverlast"))
			);
		$this->state->expects($this->never())->method('markCut');

		$listener = $this->listener(enabled: true);
		$listener->handle(new ObjectCreatedEvent($this->object()));
		$listener->handle(new ObjectUpdatedEvent($this->object(), $this->object()));
	}

	/**
	 * A deleted object loses its row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testDeleteRemovesTheRow(): void {
		$this->store->expects($this->once())->method('remove')->with('0b7c6a2e-0000-4000-8000-000000000001');
		$this->store->expects($this->never())->method('upsert');

		$this->listener(enabled: true)->handle(new ObjectDeletedEvent($this->object()));
	}

	/**
	 * Nothing is written while the index is off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testNothingWhileOff(): void {
		$this->store->expects($this->never())->method('upsert');
		$this->store->expects($this->never())->method('remove');

		$this->listener(enabled: false)->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * A cut text marks its schema, so the index never narrows that schema away.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testACutTextMarksItsSchema(): void {
		$this->state->expects($this->once())->method('markCut')->with(12);
		$this->store->expects($this->once())->method('upsert');

		$this->listener(enabled: true)->handle(new ObjectCreatedEvent($this->object(['body' => str_repeat('a', SearchIndexText::MAX_BYTES + 10)])));
	}

	/**
	 * A failing index write is logged and swallowed; the save goes on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testAFailingWriteNeverFailsTheSave(): void {
		$this->store->method('upsert')->willThrowException(new RuntimeException('deadlock'));
		$this->logger->expects($this->once())->method('warning');

		$this->listener(enabled: true)->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * An event that is not an object write touches neither the state nor the index.
	 *
	 * @return void
	 */
	public function testAnEventThatIsNotAnObjectWriteIsIgnored(): void {
		$this->state->expects($this->never())->method('enabled');
		$this->store->expects($this->never())->method('upsert');
		$this->store->expects($this->never())->method('remove');

		(new SearchIndexListener(store: $this->store, state: $this->state, logger: $this->logger))->handle(new \OCP\EventDispatcher\Event());
	}

	/**
	 * An object with no uuid has no row to key: nothing is written or removed.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAUuidIsNotIndexed(): void {
		$this->store->expects($this->never())->method('upsert');
		$this->store->expects($this->never())->method('remove');
		$this->logger->expects($this->never())->method('warning');

		$listener = $this->listener(enabled: true);
		$unkeyed = $this->object();
		$unkeyed->setUuid(null);
		$listener->handle(new ObjectCreatedEvent($unkeyed));
		$listener->handle(new ObjectDeletedEvent($unkeyed));
		$unkeyed->setUuid('');
		$listener->handle(new ObjectUpdatedEvent($unkeyed, $this->object()));
	}

	/**
	 * A row is keyed on numeric register and schema ids; an object naming them by slug is left to the table sync.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutNumericRegisterAndSchemaIdsIsNotWritten(): void {
		$this->store->expects($this->never())->method('upsert');
		$this->state->expects($this->never())->method('markCut');
		$this->logger->expects($this->never())->method('warning');

		$listener = $this->listener(enabled: true);
		$bySlug = $this->object();
		$bySlug->setRegister('zaken');
		$listener->handle(new ObjectCreatedEvent($bySlug));
		$bySchemaSlug = $this->object();
		$bySchemaSlug->setSchema('klacht');
		$listener->handle(new ObjectCreatedEvent($bySchemaSlug));
	}
}
