<?php

/**
 * One register and schema pair's answer to an instance-wide count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Runs the query on one pair with the reader's rights. A pair the reader may not
 * aggregate, or a register or schema the runner reports as not found, adds nothing;
 * any other failure is logged with its register and schema and rethrown, so a broken
 * pair never counts as zero.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class InstancePairAnswer {
	/**
	 * Constructor.
	 *
	 * @param AdhocAggregationInterface    $runner Runs one pair's query with the reader's rights.
	 * @param LoggerInterface            $logger Logs a pair whose aggregation failed.
	 */
	public function __construct(
		private readonly AdhocAggregationInterface $runner,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One pair's answer, null when the reader may not aggregate it or it no longer resolves.
	 *
	 * @param array{0: string, 1: string} $pair  The register id and the schema id.
	 * @param AggregationQuery            $query The query.
	 *
	 * @return array<string, mixed>|null The runner's envelope.
	 *
	 * @throws Throwable Any failure other than not-authorized and not-found, after it is logged.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function of(array $pair, AggregationQuery $query): ?array {
		try {
			return $this->runner->runAdhocByRef(registerRef: $pair[0], schemaRef: $pair[1], query: $query);
		} catch (NotAuthorizedException) {
			return null;
		} catch (Throwable $failure) {
			if ($this->isNotFound(failure: $failure) === true) {
				return null;
			}

			$this->failLoudly(pair: $pair, failure: $failure);
		}
	}//end of()

	/**
	 * Log the failure with its register and schema, then rethrow it.
	 *
	 * @param array{0: string, 1: string} $pair    The register id and the schema id.
	 * @param Throwable                   $failure What the runner threw.
	 *
	 * @return never
	 *
	 * @throws Throwable Always, the failure it was given.
	 */
	private function failLoudly(array $pair, Throwable $failure): never {
		$message = 'An instance-wide report count failed on register {register}, schema {schema}';
		$this->logger->error($message, ['register' => $pair[0], 'schema' => $pair[1], 'exception' => $failure]);

		throw $failure;
	}//end failLoudly()

	/**
	 * Whether the runner reported the register or schema as not found.
	 *
	 * The runner wraps it in a RuntimeException, so the cause alone tells it apart: a message that
	 * merely says "not found" (a database error about a missing table) never counts.
	 *
	 * @param Throwable $failure What the runner threw.
	 *
	 * @return bool True for a register or schema that no longer resolves.
	 */
	private function isNotFound(Throwable $failure): bool {
		if (($failure instanceof RuntimeException) === false) {
			return false;
		}

		$cause = $failure->getPrevious();

		return ($cause instanceof SchemaNotInRegisterException) === true || ($cause instanceof RegisterNotFoundException) === true;
	}//end isNotFound()
}//end class
