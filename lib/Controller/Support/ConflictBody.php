<?php

/**
 * The body of a version-conflict refusal.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-refused-write-names-the-values-that-conflict-req-cso-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ConflictReportInterface;
use OCA\OpenRegister\Service\Object\RefusedWrite;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the 409 body: the full conflict report when the write has a schema
 * and the report can be built, else the plain refusal.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-refused-write-names-the-values-that-conflict-req-cso-001
 */
final class ConflictBody {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the conflict report.
	 * @param ConflictTrail      $trail     The object's trail.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ConflictTrail $trail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The body of the 409: the full report when a schema allows one.
	 *
	 * @param VersionMismatch $mismatch The versions that disagree.
	 * @param SentWrite       $write    What the caller is writing.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-refused-write-names-the-values-that-conflict-req-cso-001
	 */
	public function of(VersionMismatch $mismatch, SentWrite $write): array {
		$plain = [
			'error' => ConflictReportInterface::ERROR,
			'code' => ConflictReportInterface::CODE,
			'message' => 'This object changed since you read it. Re-read it and try again.',
			'conflicts' => [],
			'changedBy' => null,
			'changedAt' => null,
		];
		if (($write->schema instanceof Schema) === false) {
			return $plain;
		}

		return ($this->report(mismatch: $mismatch, write: $write) ?? $plain);
	}//end of()

	/**
	 * The conflict report, or null when it could not be built.
	 *
	 * A report that could not be built must not turn a 409 into a 500: the
	 * refusal is still correct, it simply says less.
	 *
	 * @param VersionMismatch $mismatch The versions that disagree.
	 * @param SentWrite       $write    What the caller is writing.
	 *
	 * @return array<string, mixed>|null The report.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-refused-write-names-the-values-that-conflict-req-cso-001
	 */
	private function report(VersionMismatch $mismatch, SentWrite $write): ?array {
		try {
			return $this->container->get(ConflictReportInterface::class)->build(
				write: new RefusedWrite(stored: $mismatch->stored, schema: $write->schema, sent: $write->data),
				intervening: $this->trail->interveningChanges(mismatch: $mismatch)
			);
		} catch (Throwable $e) {
			$this->logger->warning(message: '[ObjectsController] a conflict body could not be built: ' . $e->getMessage(), context: []);
			return null;
		}
	}//end report()
}//end class
