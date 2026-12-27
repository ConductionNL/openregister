<?php

/**
 * OpenRegister ExampleSetRowReads
 *
 * Reads rows of the register an example set lands in, as the system, one plain array per row.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ExampleSetRowReads
 *
 * Reads rows of the register an example set lands in, as the system, one plain array per row.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetRowReads {
	/**
	 * The most rows one read returns.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * The most pages one read asks for, so a read always ends.
	 */
	private const MAX_PAGES = 20;


	/**
	 * Reads a row's id and plain array.
	 *
	 * @var ExampleSetRowValues
	 */
	private readonly ExampleSetRowValues $shape;

	/**
	 * Constructor.
	 *
	 * @param Closure         $objectService Answers the ObjectOperationsInterface, or null when it is not there.
	 * @param LoggerInterface $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $objectService,
		private readonly LoggerInterface $logger,
	) {
		$this->shape = new ExampleSetRowValues();
	}//end __construct()

	/**
	 * The object service, or null when it is not there.
	 *
	 * @return ObjectOperationsInterface|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function objects(): ?ObjectOperationsInterface {
		return ($this->objectService)();
	}//end objects()

	/**
	 * The rows of one schema that match the filters, as plain arrays.
	 *
	 * @param RegisterSchemaRef    $table   The register slug and the schema slug.
	 * @param array<string, mixed> $filters Property filters; empty reads every row.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function find(RegisterSchemaRef $table, array $filters): array {
		$service = ($this->objectService)();
		if ($service === null) {
			return [];
		}

		// A set looks rows up by a property shown only on request (a BSN): read as
		// the system, so the filter is not refused and the value is not masked.
		return $this->allPages(
			read: fn (int $page): array => self::findAllAsSystem(
				service: self::onTable(service: $service, table: $table),
				config: ['filters' => $filters, 'limit' => self::PAGE_SIZE, 'offset' => ($page * self::PAGE_SIZE)]
			),
			table: $table
		);
	}//end find()

	/**
	 * Every page a read returns, as plain rows, until a page is short, MAX_PAGES are read or a read fails.
	 *
	 * @param callable(int): array<mixed> $read  Reads one page, numbered from 0.
	 * @param RegisterSchemaRef           $table The table read, as a failure is logged.
	 *
	 * @return list<array<string, mixed>> The rows read before a failure, if one fails.
	 */
	private function allPages(callable $read, RegisterSchemaRef $table): array {
		$plain = [];
		$more  = true;
		for ($page = 0; $more === true && $page < self::MAX_PAGES; $page++) {
			try {
				$rows = $read($page);
			} catch (Throwable $e) {
				$this->logger->warning('OpenRegister: example set read failed', ['schema' => $table->schema, 'reason' => $e->getMessage()]);
				return $plain;
			}

			$plain = [...$plain, ...$this->plainRows(rows: $rows)];
			$more  = count($rows) >= self::PAGE_SIZE;
		}

		return $plain;
	}//end allPages()

	/**
	 * The object service, pointed at a table.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param RegisterSchemaRef         $table   The register and schema.
	 *
	 * @return ObjectOperationsInterface
	 */
	private static function onTable(ObjectOperationsInterface $service, RegisterSchemaRef $table): ObjectOperationsInterface {
		$service->setRegister(register: $table->register);
		$service->setSchema(schema: $table->schema);
		return $service;
	}//end onTable()

	/**
	 * One page of the table the service points at, read as the system with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service, pointed at the table.
	 * @param array<string, mixed>      $config  The filters, limit and offset.
	 *
	 * @return array<mixed>
	 */
	private static function findAllAsSystem(ObjectOperationsInterface $service, array $config): array {
		return (array) $service->runAsSystem(
			operation: static fn () => $service->findAll(config: $config, _rbac: false, _multitenancy: false)
		);
	}//end findAllAsSystem()

	/**
	 * The rows that are plain arrays (or serialise to one), as plain arrays.
	 *
	 * @param array<mixed> $rows What OpenRegister handed over.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function plainRows(array $rows): array {
		$plain = [];
		foreach ($rows as $row) {
			$row = $this->shape->plain(row: $row);
			if ($row !== null) {
				$plain[] = $row;
			}
		}

		return $plain;
	}//end plainRows()

	/**
	 * One row by its id, or null when it is not there.
	 *
	 * Null is also what a read that failed gives; a caller that must tell
	 * the two apart uses {@see self::readRow()}.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id.
	 *
	 * @return array<string, mixed>|null The row, with `id` set.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function row(ObjectRef $ref): ?array {
		return $this->readRow(ref: $ref)['row'];
	}//end row()

	/**
	 * One row by its id, and why it could not be read when that is not simply "it is not there".
	 *
	 * Only a row OpenRegister says does not exist (a miss, or null) is
	 * absent. A database error, a magic-table error or a schema that cannot
	 * be resolved says nothing about the row, so it comes back as an error:
	 * a caller must not read it as "the instance lost the object".
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id.
	 *
	 * @return array{row: array<string, mixed>|null, error: string} The row with `id` set, or null with '' when it is
	 *                                                              not there, or null with why the read failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function readRow(ObjectRef $ref): array {
		$service = ($this->objectService)();
		if ($service === null) {
			return ['row' => null, 'error' => 'OpenRegister\'s object service is not available'];
		}

		if ($ref->id === '') {
			return ['row' => null, 'error' => ''];
		}

		return $this->readFound(service: $service, ref: $ref);
	}//end readRow()

	/**
	 * One object read back as the system, as readRow answers it.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return array{row: array<string, mixed>|null, error: string}
	 */
	private function readFound(ObjectOperationsInterface $service, ObjectRef $ref): array {
		try {
			// Read back as the system: a property shown only on request comes back masked
			// otherwise, and the read-back would call a kept value 'not kept'.
			$row = $service->runAsSystem(operation: fn () => $this->findUnscoped(service: $service, ref: $ref));
		} catch (DoesNotExistException) {
			return ['row' => null, 'error' => ''];
		} catch (Throwable $e) {
			return ['row' => null, 'error' => $e->getMessage()];
		}

		return ['row' => $this->rowWithId(row: $row, id: $ref->id), 'error' => ''];
	}//end readFound()

	/**
	 * One object, read with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function findUnscoped(ObjectOperationsInterface $service, ObjectRef $ref): mixed {
		return $service->find(
			id: $ref->id,
			options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end findUnscoped()

	/**
	 * A read row as a plain array with `id` set, or null when it is none or another row.
	 *
	 * @param mixed  $row What OpenRegister handed over.
	 * @param string $id  The asked id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function rowWithId(mixed $row, string $id): ?array {
		$row = $this->shape->plain(row: $row);
		if ($row === null || $this->shape->idOf(row: $row) !== $id) {
			return null;
		}

		return (['id' => $id] + $row);
	}//end rowWithId()

}//end class
