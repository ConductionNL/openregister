<?php

/**
 * Twelve upserts of one new key leave one record: one creates it, the rest update it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\Object\UpsertOnKeyHandler;
use OCA\OpenRegister\Service\Object\UpsertOnKeyRequest;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The lookup and the save of an upsert run under one exclusive lock per key,
 * so calls with the same key take turns. Twelve workers posting the same new
 * key therefore produce one create and eleven updates of that record, and the
 * store holds exactly one record with the key. The lock double refuses a
 * second hold of a held path, as Nextcloud's provider does.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
class UpsertOnKeyTwelveWorkersTest extends TestCase {

	/** @var array<string, array<string, mixed>> The stored records by uuid. */
	private array $records = [];

	/** @var array<string, true> The lock paths held now. */
	private array $held = [];

	/** @var list<string> Every lock path acquired, in order. */
	private array $acquired = [];

	public function testTwelveWorkersWithOneNewKeyCreateOnceAndUpdateTheRest(): void {
		$handler = $this->handler();
		$created = 0;
		$updated = 0;

		for ($worker = 1; $worker <= 12; $worker++) {
			$body    = ['gemeentecode' => '0363', 'zaaknummer' => 'Z-2026-0099', 'titel' => 'Zaak van worker '.$worker];
			$outcome = $handler->upsert(
				new UpsertOnKeyRequest('zaaksleutel', $body, $this->register(), $this->schema()),
				fn (?string $uuid): ObjectEntity => $this->save(uuid: $uuid, body: $body)
			);

			if ($outcome['created'] === true) {
				$created++;
				continue;
			}

			$updated++;
		}

		$this->assertSame(1, $created, 'one call creates the record');
		$this->assertSame(11, $updated, 'every other call updates it');
		$this->assertCount(1, $this->records, 'the store holds exactly one record with the key');
		$this->assertSame('Zaak van worker 12', array_values($this->records)[0]['titel']);
		$this->assertCount(12, $this->acquired);
		$this->assertCount(1, array_unique($this->acquired), 'every call takes the same key lock');
		$this->assertSame([], $this->held, 'every lock is released');
	}

	private function handler(): UpsertOnKeyHandler {
		$locks = $this->createMock(ILockingProvider::class);
		$locks->method('acquireLock')->willReturnCallback(
			function (string $path): void {
				if (isset($this->held[$path]) === true) {
					throw new LockedException($path);
				}

				$this->held[$path] = true;
				$this->acquired[]  = $path;
			}
		);
		$locks->method('releaseLock')->willReturnCallback(
			function (string $path): void {
				unset($this->held[$path]);
			}
		);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = ($config['filters'] ?? []);
				$found   = [];
				foreach ($this->records as $uuid => $record) {
					if ($record['gemeentecode'] === ($filters['gemeentecode'] ?? null)
						&& $record['zaaknummer'] === ($filters['zaaknummer'] ?? null)
					) {
						$found[] = ['@self' => ['id' => $uuid]];
					}
				}

				return $found;
			}
		);

		return new UpsertOnKeyHandler(
			evaluator: new UniqueConstraintEvaluator(),
			matchResolver: new MatchResolver(objectService: $objects, logger: new NullLogger()),
			lockingProvider: $locks
		);
	}

	/**
	 * Store the body: a new record for null, else over the named one.
	 *
	 * @param string|null          $uuid The record to update, or null to create.
	 * @param array<string, mixed> $body The body.
	 *
	 * @return ObjectEntity
	 */
	private function save(?string $uuid, array $body): ObjectEntity {
		$this->assertNotSame([], $this->held, 'the save runs while the key lock is held');
		$uuid = ($uuid ?? 'zaak-'.(count($this->records) + 1));
		$this->records[$uuid] = $body;

		$entity = new ObjectEntity();
		$entity->setUuid($uuid);

		return $entity;
	}

	private function register(): Register {
		$register = new Register();
		$register->setId(3);

		return $register;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			['uniqueConstraints' => ['zaaksleutel' => ['properties' => ['gemeentecode', 'zaaknummer'], 'action' => 'refuse']]]
		);

		return $schema;
	}
}
