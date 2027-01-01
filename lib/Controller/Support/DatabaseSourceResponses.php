<?php

/**
 * OpenRegister database source responses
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The responses for the database operations of a `type: database` source.
 *
 * Connection test, query preview, introspection and the table picker each map
 * their failures to a fixed status and sentence, and never echo the
 * database's own message to the client.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DatabaseSourceResponses {

	/**
	 * Bundle what the responses need.
	 *
	 * @param SourcesDomain   $domain The domain services (connections, preview, introspection).
	 * @param IL10N           $l10n   The localization service.
	 * @param LoggerInterface $logger The logger for refused or failed operations.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function __construct(
		private readonly SourcesDomain $domain,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Open the source's read-only connection and run a trivial read over it.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse Success, or a 502/503 error with a fixed message.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function testConnection(Source $source): JSONResponse {
		try {
			$connection = $this->domain->connectionFactory->getConnection(source: $source);
		} catch (DbalConnectionException $exception) {
			// Fail closed: credential/driver/config problem, source unreachable.
			return $this->unreachable();
		}

		return $this->probe(connection: $connection);
	}//end testConnection()

	/**
	 * Preview the query on the source, mapping each refusal to its status.
	 *
	 * @param Source $source The database source.
	 * @param string $query  The statement to preview.
	 *
	 * @return JSONResponse The preview, or 400/502/503.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function queryPreview(Source $source, string $query): JSONResponse {
		try {
			return new JSONResponse(data: $this->domain->queryPreview->preview(source: $source, query: $query));
		} catch (InvalidArgumentException $exception) {
			return $this->fail(message: $exception->getMessage(), status: 400);
		} catch (DbalConnectionException $exception) {
			return $this->unreachable();
		} catch (QueryPreviewException $exception) {
			return $this->refusedByDatabase(exception: $exception);
		}//end try
	}//end queryPreview()

	/**
	 * Introspect the source into a virtual register and its schemas.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse The introspection summary, or a 502/503 error.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function introspect(Source $source): JSONResponse {
		try {
			$summary = $this->domain->introspectionService->introspect(source: $source);
		} catch (DbalConnectionException $exception) {
			return $this->unreachable();
		} catch (Throwable $exception) {
			return $this->introspectionFailed(exception: $exception);
		}

		return new JSONResponse(data: $summary);
	}//end introspect()

	/**
	 * The tables and views of the source, for the table picker.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse The names, or a 502/503 error.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function tables(Source $source): JSONResponse {
		try {
			return new JSONResponse(data: $this->domain->introspectionService->listTables(source: $source));
		} catch (DbalConnectionException $exception) {
			return $this->unreachable();
		} catch (Throwable $exception) {
			return $this->introspectionFailed(exception: $exception);
		}
	}//end tables()

	/**
	 * Run a trivial read over an open connection.
	 *
	 * @param Connection $connection The read-only connection.
	 *
	 * @return JSONResponse Success, or a 502 when the source answered with an error.
	 */
	private function probe(Connection $connection): JSONResponse {
		try {
			$connection->executeQuery($connection->getDatabasePlatform()->getDummySelectSQL());
		} catch (Throwable $exception) {
			return $this->fail(message: $this->l10n->t('The database source returned an error'), status: 502);
		}

		return new JSONResponse(data: ['success' => true]);
	}//end probe()

	/**
	 * The 503 for a source whose connection could not be opened.
	 *
	 * @return JSONResponse The 503 with a fixed message.
	 */
	private function unreachable(): JSONResponse {
		return $this->fail(message: $this->l10n->t('Could not connect to the database source'), status: 503);
	}//end unreachable()

	/**
	 * Log a query the database refused and answer 502 with its error class only.
	 *
	 * @param QueryPreviewException $exception The refusal.
	 *
	 * @return JSONResponse The 502, never carrying the database's own message.
	 */
	private function refusedByDatabase(QueryPreviewException $exception): JSONResponse {
		$this->logger->warning(
			'[SourcesController] query preview refused by the database: ' . $exception->errorClass,
			['exception' => $exception->getPrevious()]
		);
		return new JSONResponse(
			data: ['error' => $this->l10n->t('The database refused the query.'), 'errorClass' => $exception->errorClass],
			statusCode: 502
		);
	}//end refusedByDatabase()

	/**
	 * Log an unexpected introspection failure and answer a fixed 502.
	 *
	 * Never echo raw exception text to the client (it may carry DSN fragments
	 * or SQL); log it server-side and return a fixed message.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse The 502.
	 */
	private function introspectionFailed(Throwable $exception): JSONResponse {
		$this->logger->error(
			'[SourcesController] introspection failed: ' . $exception->getMessage(),
			['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception]
		);
		return $this->fail(message: $this->l10n->t('Introspection failed'), status: 502);
	}//end introspectionFailed()

	/**
	 * An error response with a message.
	 *
	 * @param string $message The message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function fail(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end fail()
}//end class
