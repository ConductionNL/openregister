<?php

/**
 * SourceDatabaseActions: tests, previews and introspects a database source for the sources API.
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
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The database-source actions of the sources API, each answering with the status the API documents.
 *
 * Split out of SourcesController so the controller stays under the coupling limit. The caller
 * has already checked that the user is an administrator and that the source is a database source.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourceDatabaseActions {

	/**
	 * Constructor.
	 *
	 * @param SourcesDomain     $domain   The connection factory, query preview and introspection services.
	 * @param SourcesPlatform   $platform The translator for the error messages.
	 * @param ControllerSession $session  The logger.
	 */
	public function __construct(
		private readonly SourcesDomain $domain,
		private readonly SourcesPlatform $platform,
		private readonly ControllerSession $session,
	) {
	}//end __construct()

	/**
	 * Connect to the source and run the platform's dummy select.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse `{success: true}`, 503 without a connection or 502 on a database error.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function test(Source $source): JSONResponse {
		try {
			$connection = $this->domain->connectionFactory->getConnection(source: $source);
		} catch (DbalConnectionException $exception) {
			// Fail closed: credential/driver/config problem — source unreachable.
			return $this->failure(message: $this->platform->l10n->t('Could not connect to the database source'), status: 503);
		}

		return $this->probe(connection: $connection);
	}//end test()

	/**
	 * Preview a read-only query on the source.
	 *
	 * @param Source $source The database source.
	 * @param string $query  The SELECT to preview.
	 *
	 * @return JSONResponse The preview, 400 for a refused query, 503 without a connection or 502 when the database refuses it.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function preview(Source $source, string $query): JSONResponse {
		return $this->previewOrFail(source: $source, query: $query);
	}//end preview()

	/**
	 * Summarise the source's tables and columns.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse The summary, 503 without a connection or 502 when introspection fails.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function introspect(Source $source): JSONResponse {
		try {
			$summary = $this->domain->introspectionService->introspect(source: $source);
		} catch (DbalConnectionException $exception) {
			return $this->failure(message: $this->platform->l10n->t('Could not connect to the database source'), status: 503);
		} catch (Throwable $exception) {
			return $this->introspectionFailed(exception: $exception);
		}

		return new JSONResponse(data: $summary);
	}//end introspect()

	/**
	 * List the source's tables.
	 *
	 * @param Source $source The database source.
	 *
	 * @return JSONResponse The tables, 503 without a connection or 502 when introspection fails.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function tables(Source $source): JSONResponse {
		try {
			return new JSONResponse(data: $this->domain->introspectionService->listTables(source: $source));
		} catch (DbalConnectionException $exception) {
			return $this->failure(message: $this->platform->l10n->t('Could not connect to the database source'), status: 503);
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
			return $this->failure(message: $this->platform->l10n->t('The database source returned an error'), status: 502);
		}

		return new JSONResponse(data: ['success' => true]);
	}//end probe()

	/**
	 * Preview the query on the source, mapping each refusal to its status.
	 *
	 * @param Source $source The database source.
	 * @param string $query  The statement to preview.
	 *
	 * @return JSONResponse The preview, or 400/502/503.
	 */
	private function previewOrFail(Source $source, string $query): JSONResponse {
		try {
			return new JSONResponse(data: $this->domain->queryPreview->preview(source: $source, query: $query));
		} catch (InvalidArgumentException $exception) {
			return $this->failure(message: $exception->getMessage(), status: 400);
		} catch (DbalConnectionException $exception) {
			return $this->failure(message: $this->platform->l10n->t('Could not connect to the database source'), status: 503);
		} catch (QueryPreviewException $exception) {
			return $this->refusedByDatabase(exception: $exception);
		}//end try
	}//end previewOrFail()

	/**
	 * Log a query the database refused and answer 502 with its error class only.
	 *
	 * @param QueryPreviewException $exception The refusal.
	 *
	 * @return JSONResponse The 502, never carrying the database's own message.
	 */
	private function refusedByDatabase(QueryPreviewException $exception): JSONResponse {
		$this->session->logger->warning(
			'[SourcesController] query preview refused by the database: ' . $exception->errorClass,
			['exception' => $exception->getPrevious()]
		);
		return new JSONResponse(
			data: ['error' => $this->platform->l10n->t('The database refused the query.'), 'errorClass' => $exception->errorClass],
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
		$this->session->logger->error(
			'[SourcesController] introspection failed: ' . $exception->getMessage(),
			['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception]
		);
		return $this->failure(message: $this->platform->l10n->t('Introspection failed'), status: 502);
	}//end introspectionFailed()

	/**
	 * A JSON error response.
	 *
	 * @param string $message The translated message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failure(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end failure()
}//end class
