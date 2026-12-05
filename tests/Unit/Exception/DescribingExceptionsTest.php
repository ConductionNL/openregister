<?php

/**
 * Six exceptions that build their own sentence from what they were given: a
 * rejected analyze request, a schema import refusal, a search-term syntax
 * error, a tenant quota, an unknown metadata field and an append-only write
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Exception\UnknownMetadataFieldException;
use OCA\OpenRegister\Middleware\TenantQuotaExceededException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's sentence, code and accessors, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class DescribingExceptionsTest extends TestCase {

	/**
	 * Statuses with whether they are the caller's request error.
	 *
	 * @return array<string, array{0: int, 1: bool}>
	 */
	public static function statuses(): array {
		return [
			'399'          => [399, false],
			'400 is first' => [400, true],
			'422'          => [422, true],
			'499 is last'  => [499, true],
			'500'          => [500, false],
			'200'          => [200, false],
		];
	}//end statuses()

	/**
	 * Only a 4xx is a request error, never a server error or a success.
	 *
	 * @param int  $status   The HTTP status.
	 * @param bool $expected Whether it is a request error.
	 *
	 * @return void
	 */
	#[DataProvider('statuses')]
	public function testOnlyA4xxIsARequestError(int $status, bool $expected): void {
		$this->assertSame($expected, AnalyzeRequestRejectedException::isRequestError($status));
	}//end testOnlyA4xxIsARequestError()

	/**
	 * A rejected analyze request names the service and status, and appends
	 * the detail cut to 500 characters only when there is one.
	 *
	 * @return void
	 */
	public function testARejectedAnalyzeRequestCutsItsDetail(): void {
		$bare = new AnalyzeRequestRejectedException('Presidio', 400);

		$this->assertSame('Presidio rejected the analyze request with HTTP 400', $bare->getMessage());
		$this->assertSame('Presidio', $bare->getService());
		$this->assertSame(400, $bare->getStatus());

		$long = new AnalyzeRequestRejectedException('Presidio', 413, str_repeat('é', 600));

		$this->assertSame('Presidio rejected the analyze request with HTTP 413: '.str_repeat('é', 500), $long->getMessage());
	}//end testARejectedAnalyzeRequestCutsItsDetail()

	/**
	 * A schema import refusal is a 400 by default; an unknown reference is a
	 * 404 and an undetectable dialect a 422 listing the supported ones.
	 *
	 * @return void
	 */
	public function testSchemaImportRefusalsCarryTheirStatus(): void {
		$previous = new RuntimeException('parse');
		$plain    = new SchemaImportException('Not a schema.', previous: $previous);

		$this->assertSame(400, $plain->getHttpStatus());
		$this->assertSame(0, $plain->getCode());
		$this->assertSame($previous, $plain->getPrevious());

		$unknown = SchemaImportException::unknownReference('#/definitions/Zaak', 'OpenAPI');

		$this->assertSame(404, $unknown->getHttpStatus());
		$this->assertSame('Unknown OpenAPI reference: #/definitions/Zaak', $unknown->getMessage());

		$undetectable = SchemaImportException::undetectableDialect(['json-schema', 'openapi', 'xsd']);

		$this->assertSame(422, $undetectable->getHttpStatus());
		$this->assertSame(
			'Could not determine the schema dialect of the uploaded document. Pass an explicit "dialect" parameter. '
			.'Supported dialects: json-schema, openapi, xsd.',
			$undetectable->getMessage()
		);
	}//end testSchemaImportRefusalsCarryTheirStatus()

	/**
	 * A search-term syntax error names the reason and position and keeps the
	 * term, empty when none was given.
	 *
	 * @return void
	 */
	public function testASyntaxErrorNamesReasonAndPosition(): void {
		$error = new SearchTermSyntaxException('Unclosed quote', 7, '"gemeente zuid');

		$this->assertSame('Unclosed quote at position 7.', $error->getMessage());
		$this->assertSame('Unclosed quote', $error->getReason());
		$this->assertSame(7, $error->getPosition());
		$this->assertSame('"gemeente zuid', $error->getTerm());
		$this->assertSame('', (new SearchTermSyntaxException('Empty group', 0))->getTerm());
	}//end testASyntaxErrorNamesReasonAndPosition()

	/**
	 * A tenant over its quota is a 429 carrying the quota, the reset moment
	 * and the retry delay.
	 *
	 * @return void
	 */
	public function testATenantOverItsQuotaIsA429(): void {
		$exception = new TenantQuotaExceededException('Quota of 1000 requests per hour reached.', 1000, '2026-12-05T20:00:00Z', 1500);

		$this->assertSame(429, $exception->getCode());
		$this->assertSame('Quota of 1000 requests per hour reached.', $exception->getMessage());
		$this->assertSame(1000, $exception->getQuota());
		$this->assertSame('2026-12-05T20:00:00Z', $exception->getResetAt());
		$this->assertSame(1500, $exception->getRetryAfter());
	}//end testATenantOverItsQuotaIsA429()

	/**
	 * An unknown metadata field lists the filterable ones sorted and without
	 * their leading underscores, and keeps the known columns as given.
	 *
	 * @return void
	 */
	public function testAnUnknownMetadataFieldListsTheKnownOnesSorted(): void {
		$known     = ['_updated', '_created', 'owner', '__organisation'];
		$exception = new UnknownMetadataFieldException('creator', $known);

		$this->assertSame(
			'Unknown "@self" metadata field "creator". Filterable metadata fields are: created, organisation, owner, updated.',
			$exception->getMessage()
		);
		$this->assertSame(400, $exception->getCode());
		$this->assertSame('creator', $exception->getField());
		$this->assertSame($known, $exception->getKnown());
		$this->assertSame(
			'Unknown "@self" metadata field "x". Filterable metadata fields are: .',
			(new UnknownMetadataFieldException('x'))->getMessage()
		);
	}//end testAnUnknownMetadataFieldListsTheKnownOnesSorted()

	/**
	 * An append-only write is a 405 naming the schema and operation, update
	 * by default, in the sentence and the body.
	 *
	 * @return void
	 */
	public function testAnAppendOnlyWriteIsA405NamingTheOperation(): void {
		$update = new AppendOnlyException('audit-log');
		$delete = new AppendOnlyException('audit-log', 'delete');

		$this->assertSame(405, $update->getCode());
		$this->assertSame('update', $update->getOperation());
		$this->assertSame('audit-log', $update->getSchemaIdentifier());
		$this->assertSame(
			'SCHEMA_APPEND_ONLY: Schema "audit-log" is append-only; delete operations are not permitted.',
			$delete->getMessage()
		);
		$this->assertSame(
			['error' => 'SCHEMA_APPEND_ONLY', 'message' => $delete->getMessage(), 'schema' => 'audit-log', 'operation' => 'delete'],
			$delete->toResponseBody()
		);
	}//end testAnAppendOnlyWriteIsA405NamingTheOperation()
}//end class
