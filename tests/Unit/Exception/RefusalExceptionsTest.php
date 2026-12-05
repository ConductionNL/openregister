<?php

/**
 * Four refusals that carry their own sentence and response shape: a broken
 * reference, a reference cycle, a refused API version and a refused acting human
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

use OCA\OpenRegister\Exception\ActingHumanRefusedException;
use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\CircularReferenceException;
use OCA\OpenRegister\Exception\ReferenceCycle;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Middleware\Exception\ApiVersionRefusedException;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's message, code and structured form, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class RefusalExceptionsTest extends TestCase {

	/**
	 * A broken reference without a message reads as the structured sentence
	 * naming the uuid, the schema and the property, as a 422.
	 *
	 * @return void
	 */
	public function testABrokenReferenceDefaultsToTheStructuredSentence(): void {
		$reference = new BrokenReference('zaaktype', 'uuid-1', 'zaaktypen', 'catalogi');
		$exception = new ReferenceValidationException($reference);

		$this->assertInstanceOf(ValidationException::class, $exception);
		$this->assertSame("Referenced object 'uuid-1' not found in schema 'zaaktypen' for property 'zaaktype'", $exception->getMessage());
		$this->assertSame(422, $exception->getCode());
		$this->assertSame('zaaktype', $exception->getPropertyName());
		$this->assertSame('uuid-1', $exception->getReferencedUuid());
		$this->assertSame('zaaktypen', $exception->getTargetSchemaSlug());
		$this->assertSame('catalogi', $exception->getTargetRegister());
		$this->assertSame(
			[
				'propertyName'     => 'zaaktype',
				'referencedUuid'   => 'uuid-1',
				'targetSchemaSlug' => 'zaaktypen',
				'targetRegister'   => 'catalogi',
				'message'          => "Referenced object 'uuid-1' not found in schema 'zaaktypen' for property 'zaaktype'",
				'code'             => 422,
			],
			$exception->toArray()
		);
	}//end testABrokenReferenceDefaultsToTheStructuredSentence()

	/**
	 * Messages a caller may hand a broken reference: a non-empty one wins, an
	 * empty or absent one falls back to the structured sentence.
	 *
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public static function referenceMessages(): array {
		$default = "Referenced object 'u' not found in schema 's' for property 'p'";

		return [
			'absent'      => [null, $default],
			'empty'       => ['', $default],
			'the caller\'s' => ['Kies een bestaand zaaktype.', 'Kies een bestaand zaaktype.'],
		];
	}//end referenceMessages()

	/**
	 * The caller's message wins only when it says something.
	 *
	 * @param string|null $message  The caller's message.
	 * @param string      $expected The message the exception carries.
	 *
	 * @return void
	 */
	#[DataProvider('referenceMessages')]
	public function testOnlyANonEmptyCallerMessageWins(?string $message, string $expected): void {
		$previous  = new RuntimeException('lookup failed');
		$exception = new ReferenceValidationException(new BrokenReference('p', 'u', 's'), $message, 400, $previous);

		$this->assertSame($expected, $exception->getMessage());
		$this->assertSame(400, $exception->getCode());
		$this->assertSame($previous, $exception->getPrevious());
		$this->assertNull($exception->getTargetRegister());
		$this->assertNull($exception->toArray()['targetRegister']);
	}//end testOnlyANonEmptyCallerMessageWins()

	/**
	 * A cycle names the uuid and schema and carries the chain that caused it.
	 *
	 * @return void
	 */
	public function testACycleNamesItsObjectAndCarriesTheChain(): void {
		$chain     = [['uuid' => 'a', 'schema' => 'zaak'], ['uuid' => 'b', 'schema' => 'zaak']];
		$exception = new CircularReferenceException(new ReferenceCycle('a', 'zaak', $chain));

		$this->assertInstanceOf(ValidationException::class, $exception);
		$this->assertSame("Circular reference detected for object 'a' in schema 'zaak'", $exception->getMessage());
		$this->assertSame(422, $exception->getCode());
		$this->assertSame('a', $exception->getReferencedUuid());
		$this->assertSame('zaak', $exception->getTargetSchemaSlug());
		$this->assertSame($chain, $exception->getCycle());
		$this->assertSame(
			['referencedUuid' => 'a', 'targetSchemaSlug' => 'zaak', 'cycle' => $chain, 'message' => $exception->getMessage(), 'code' => 422],
			$exception->toArray()
		);
		$this->assertSame([], (new CircularReferenceException(new ReferenceCycle('x', 'y'), 409))->getCycle());
		$this->assertSame(409, (new CircularReferenceException(new ReferenceCycle('x', 'y'), 409))->getCode());
	}//end testACycleNamesItsObjectAndCarriesTheChain()

	/**
	 * A withdrawn version is a 410 naming its successor, in the sentence, the
	 * body and a successor-version Link header.
	 *
	 * @return void
	 */
	public function testAWithdrawnVersionPointsAtItsSuccessor(): void {
		$version = $this->createMock(ApiVersionInterface::class);
		$version->method('identifier')->willReturn('1');
		$version->method('successorIdentifier')->willReturn('2');

		$exception = ApiVersionRefusedException::withdrawn($version, ['2', '3']);
		$response  = $exception->toResponse();

		$this->assertSame('API version 1 has been withdrawn. Use version 2.', $exception->getMessage());
		$this->assertSame(410, $exception->getCode());
		$this->assertSame(410, $response->getStatus());
		$this->assertSame(
			['error' => 'API version 1 has been withdrawn. Use version 2.', 'requestedVersion' => '1', 'servedVersions' => ['2', '3'], 'successorVersion' => '2'],
			$response->getData()
		);
		$this->assertSame('</apps/openregister/api/versions/2/oas>; rel="successor-version"', $response->getHeaders()['Link']);
	}//end testAWithdrawnVersionPointsAtItsSuccessor()

	/**
	 * An unknown version is a 400 listing the served versions, with no
	 * successor in the body and no Link header.
	 *
	 * @return void
	 */
	public function testAnUnknownVersionListsTheServedOnes(): void {
		$exception = ApiVersionRefusedException::unknown('9', ['1', '2']);
		$response  = $exception->toResponse();

		$this->assertSame('API version "9" is not served by this instance. Served versions: 1, 2.', $exception->getMessage());
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			['error' => 'API version "9" is not served by this instance. Served versions: 1, 2.', 'requestedVersion' => '9', 'servedVersions' => ['1', '2']],
			$response->getData()
		);
		$this->assertArrayNotHasKey('Link', $response->getHeaders());
	}//end testAnUnknownVersionListsTheServedOnes()

	/**
	 * Both acting-human refusals are 403s with their machine-readable error;
	 * only the not-delegated one names the user.
	 *
	 * @return void
	 */
	public function testActingHumanRefusalsNameTheUserOnlyWhenOneWasNamed(): void {
		$required     = ActingHumanRefusedException::required();
		$notDelegated = ActingHumanRefusedException::notDelegated('ines');

		$this->assertSame(403, $required->getCode());
		$this->assertSame('acting-human-required', $required->getError());
		$this->assertSame('acting-human-required', $required->getMessage());
		$this->assertNull($required->getActingUser());
		$this->assertSame(['error' => 'acting-human-required'], $required->toResponseBody());

		$this->assertSame(403, $notDelegated->getCode());
		$this->assertSame(ActingHumanRefusedException::NOT_DELEGATED, $notDelegated->getError());
		$this->assertSame('ines', $notDelegated->getActingUser());
		$this->assertSame(['error' => 'acting-human-not-delegated', 'actingUser' => 'ines'], $notDelegated->toResponseBody());
	}//end testActingHumanRefusalsNameTheUserOnlyWhenOneWasNamed()
}//end class
