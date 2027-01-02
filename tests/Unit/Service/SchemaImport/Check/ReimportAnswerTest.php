<?php

/**
 * Unit tests for ReimportAnswer: a reimport answered as a status and a body, never as an exception.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceReimport;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateFailure;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each refusal of a reimport has its own status and error body.
 */
#[CoversClass(ReimportAnswer::class)]
#[UsesClass(ReimportRequest::class)]
#[UsesClass(SourceUpdateFailure::class)]
#[UsesClass(SchemaFetchException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\SchemaImportException::class)]
final class ReimportAnswerTest extends TestCase {
	private SourceReimport&MockObject $reimport;
	private ReimportAnswer $answer;

	protected function setUp(): void {
		$this->reimport = $this->createMock(SourceReimport::class);
		$this->answer   = new ReimportAnswer(reimport: $this->reimport);
	}

	private function schemaFrom(?array $configuration): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		return $schema;
	}

	public function testASchemaWithoutAProviderIsNotAnsweredAtAll(): void {
		$this->reimport->expects(self::never())->method('reimport');

		self::assertNull($this->answer->forSchema($this->schemaFrom(null), []));
		self::assertNull($this->answer->forSchema($this->schemaFrom(['importSource' => []]), []));
		self::assertNull($this->answer->forSchema($this->schemaFrom(['importSource' => ['provider' => 7]]), []));
	}

	public function testASchemaWithAProviderIsReimportedWithTheRequestParams(): void {
		$schema = $this->schemaFrom(['importSource' => ['provider' => 'don']]);
		$this->reimport->expects(self::once())->method('reimport')
			->with(
				$schema,
				self::callback(static fn (ReimportRequest $request): bool => $request->apply === true)
			)
			->willReturn(['status' => 200, 'body' => ['ok' => true]]);

		$result = $this->answer->forSchema($schema, ['apply' => true]);

		self::assertSame(['status' => 200, 'body' => ['ok' => true]], $result);
	}

	public function testAnInvalidRequestIsA400NamingTheChangeNotice(): void {
		$this->reimport->method('reimport')->willThrowException(new InvalidArgumentException('The change notice is too long.'));

		$result = $this->answer->answer(new Schema(), []);

		self::assertSame(400, $result['status']);
		self::assertSame('invalid_request', $result['body']['error']);
		self::assertSame('The change notice is too long.', $result['body']['message']);
		self::assertSame(['field' => 'changeNotice'], $result['body']['detail']);
	}

	public function testAFetchFailureKeepsItsOwnStatusAndErrorBody(): void {
		$failure = new SchemaFetchException(['errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'The provider did not answer.', 'detail' => ['host' => 'example.org']]);
		$this->reimport->method('reimport')->willThrowException($failure);

		$result = $this->answer->answer(new Schema(), []);

		self::assertSame(502, $result['status']);
		self::assertSame(
			['error' => 'provider_unreachable', 'message' => 'The provider did not answer.', 'detail' => ['host' => 'example.org']],
			$result['body']
		);
	}

	public function testAVanishedReferenceAsksForARelink(): void {
		$this->reimport->method('reimport')->willThrowException(new SchemaImportException('Reference gone.', 404));

		$result = $this->answer->answer(new Schema(), []);

		self::assertSame(404, $result['status']);
		self::assertSame('reference_not_found', $result['body']['error']);
		self::assertSame(['action' => 'relink', 'reason' => 'Reference gone.'], $result['body']['detail']);
	}

	public function testAnyOtherImportFailureIsASourceUpdateFailure(): void {
		$this->reimport->method('reimport')->willThrowException(new SchemaImportException('Write refused.', 409));

		$result = $this->answer->answer(new Schema(), []);

		self::assertSame(409, $result['status']);
		self::assertSame(['error' => 'source_update_failed', 'message' => 'Write refused.', 'detail' => []], $result['body']);
	}
}
