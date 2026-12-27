<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Search\Controller\Support\ReportGenerationFailures;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLScalars;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ReportGenerationFailures::response (how a failed report generation answers) and
 * GraphQLScalars::all (the custom scalars every generated schema shares), called directly.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
class ReportFailuresAndScalarsDirectTest extends TestCase {

	/**
	 * @return array<string, array{0: \Throwable, 1: int}>
	 */
	public static function known(): array {
		return [
			'a bad request' => [new InvalidArgumentException('no such period'), 400],
			'not allowed' => [new NotAuthorizedException('not yours'), 403],
			'a missing row' => [new DoesNotExistException('no template'), 404],
			'a runtime miss' => [new RuntimeException('template file gone'), 404],
		];
	}//end known()

	#[DataProvider('known')]
	public function testAKnownFailureAnswersItsStatusWithItsMessageAndIsNotLogged(\Throwable $error, int $status): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new ReportGenerationFailures($logger))->response('tpl-1', $error);
		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['error' => $error->getMessage()], $response->getData());
	}//end testAKnownFailureAnswersItsStatusWithItsMessageAndIsNotLogged()

	public function testABadRequestAnswers400WithTheSameBodyAsAnInvalidArgument(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$failures = new ReportGenerationFailures($logger);

		$refused = $failures->badRequest(message: '`year` is required');
		$thrown = $failures->response('woo-compliance', new \InvalidArgumentException('`year` is required'));

		$this->assertSame(400, $refused->getStatus());
		$this->assertSame($thrown->getStatus(), $refused->getStatus());
		$this->assertSame($thrown->getData(), $refused->getData());
	}//end testABadRequestAnswers400WithTheSameBodyAsAnInvalidArgument()

	public function testAMissingOfficeServerIsItsOwnAnswerNotARuntimeMiss(): void {
		$error = new OfficeServerRequiredException();
		$response = (new ReportGenerationFailures($this->createMock(LoggerInterface::class)))->response('tpl-1', $error);

		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $response->getStatus());
		$this->assertSame($error->toResponseData(), $response->getData());
	}//end testAMissingOfficeServerIsItsOwnAnswerNotARuntimeMiss()

	public function testAnUnexpectedFailureIsLoggedAndAnswersAGeneric500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[ReportTemplateController] Generation failed',
			['templateId' => 'tpl-9', 'error' => 'secret internals']
		);

		$response = (new ReportGenerationFailures($logger))->response('tpl-9', new LogicException('secret internals'));
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Generation failed; see server logs for details'], $response->getData());
	}//end testAnUnexpectedFailureIsLoggedAndAnswersAGeneric500()

	public function testTheScalarsAreKeyedByTheirOwnNames(): void {
		$scalars = (new GraphQLScalars())->all();
		$this->assertSame(['DateTime', 'UUID', 'Email', 'URI', 'JSON'], array_keys($scalars));
		foreach ($scalars as $key => $scalar) {
			$this->assertSame($key, $scalar->name);
		}

		$this->assertNotSame($scalars['JSON'], (new GraphQLScalars())->all()['JSON'], 'each call builds its own set');
	}//end testTheScalarsAreKeyedByTheirOwnNames()
}//end class
