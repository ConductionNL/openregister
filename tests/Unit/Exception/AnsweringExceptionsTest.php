<?php

/**
 * Four exceptions that carry the HTTP answer they are turned into: an
 * organisation taken from a property, a refused deployment, an unavailable
 * dependency and a refused upsert on a key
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

use OCA\OpenRegister\Exception\OrganisationFromPropertyException;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentRefusedException;
use OCA\OpenRegister\Service\Object\UpsertOnKeyException;
use OCA\OpenRegister\Service\Resilience\DependencyUnavailableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's status, body and message, tested on the exception itself
 * rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class AnsweringExceptionsTest extends TestCase {

	/**
	 * The three organisation-from-property refusals with their code and status.
	 *
	 * @return array<string, array{0: OrganisationFromPropertyException, 1: string, 2: int, 3: string}>
	 */
	public static function organisationRefusals(): array {
		return [
			'unknown'      => [
				OrganisationFromPropertyException::unknown('gemeente', 'org-9'),
				OrganisationFromPropertyException::UNKNOWN,
				422,
				'"gemeente" names the organisation "org-9", which does not exist.',
			],
			'not a member' => [
				OrganisationFromPropertyException::notAMember('gemeente', 'org-9'),
				OrganisationFromPropertyException::NOT_A_MEMBER,
				403,
				'"gemeente" names the organisation "org-9", which you are not a member of.',
			],
		];
	}//end organisationRefusals()

	/**
	 * An unknown organisation is a 422 and a non-member a 403, each body
	 * naming the code, property, organisation and message and nothing else.
	 *
	 * @param OrganisationFromPropertyException $refusal The refusal.
	 * @param string                            $code    Its machine-readable code.
	 * @param int                               $status  Its HTTP status.
	 * @param string                            $message Its sentence.
	 *
	 * @return void
	 */
	#[DataProvider('organisationRefusals')]
	public function testAnOrganisationRefusalAnswersItsStatusAndBody(OrganisationFromPropertyException $refusal, string $code, int $status, string $message): void {
		$this->assertSame($status, $refusal->getStatusCode());
		$this->assertSame($message, $refusal->getMessage());
		$this->assertSame(
			['error' => $code, 'property' => 'gemeente', 'organisation' => 'org-9', 'message' => $message],
			$refusal->getBody()
		);
	}//end testAnOrganisationRefusalAnswersItsStatusAndBody()

	/**
	 * A contradiction is a 422 that also names the organisation given in
	 * `@self.organisation`, after the four common keys.
	 *
	 * @return void
	 */
	public function testAContradictionAlsoNamesTheSelfOrganisation(): void {
		$refusal = OrganisationFromPropertyException::contradiction('gemeente', 'org-9', 'org-1');
		$message = 'The organisation "org-1" given in @self.organisation is not the one "gemeente" names ("org-9"). '
			.'This schema takes the organisation from "gemeente"; leave @self.organisation out.';

		$this->assertSame(422, $refusal->getStatusCode());
		$this->assertSame($message, $refusal->getMessage());
		$this->assertSame(
			[
				'error'            => OrganisationFromPropertyException::CONTRADICTION,
				'property'         => 'gemeente',
				'organisation'     => 'org-9',
				'message'          => $message,
				'selfOrganisation' => 'org-1',
			],
			$refusal->getBody()
		);
	}//end testAContradictionAlsoNamesTheSelfOrganisation()

	/**
	 * A refused deployment is a 409 by default with no refusals; its body
	 * always reports nothing applied.
	 *
	 * @return void
	 */
	public function testARefusedDeploymentDefaultsToAConflictThatAppliedNothing(): void {
		$refusal = new DeploymentRefusedException(DeploymentRefusedException::REASON_EMPTY, 'The set holds no pending value.');

		$this->assertSame('empty', $refusal->getReason());
		$this->assertSame(409, $refusal->getStatusCode());
		$this->assertSame([], $refusal->getRefusals());
		$this->assertSame(
			['error' => 'empty', 'message' => 'The set holds no pending value.', 'refusals' => [], 'applied' => 0],
			$refusal->toResponseBody()
		);
	}//end testARefusedDeploymentDefaultsToAConflictThatAppliedNothing()

	/**
	 * A deployment refused per value carries each value's refusal and the
	 * status it was given.
	 *
	 * @return void
	 */
	public function testARefusedDeploymentCarriesEachValuesRefusal(): void {
		$refusals = [['address' => 'openregister/retention', 'reason' => 'below the legal minimum']];
		$refusal  = new DeploymentRefusedException(DeploymentRefusedException::REASON_VALUE_REFUSED, 'One value would not apply.', $refusals, 422);

		$this->assertSame(422, $refusal->getStatusCode());
		$this->assertSame($refusals, $refusal->getRefusals());
		$this->assertSame($refusals, $refusal->toResponseBody()['refusals']);
		$this->assertSame(0, $refusal->toResponseBody()['applied']);
	}//end testARefusedDeploymentCarriesEachValuesRefusal()

	/**
	 * Breaker keys with the dependency class they belong to.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function breakerKeys(): array {
		return [
			'bare class'         => ['solr', 'solr'],
			'class and target'   => ['http:api.example.nl', 'http'],
			'only the first cut' => ['http:host:8443', 'http'],
			'empty'              => ['', ''],
		];
	}//end breakerKeys()

	/**
	 * The dependency class is the part of the key before the first colon.
	 *
	 * @param string $key      The breaker key.
	 * @param string $expected The dependency class.
	 *
	 * @return void
	 */
	#[DataProvider('breakerKeys')]
	public function testTheDependencyIsTheKeyBeforeTheFirstColon(string $key, string $expected): void {
		$this->assertSame($expected, DependencyUnavailableException::classOf($key));
		$this->assertSame($expected, (new DependencyUnavailableException($key, 30))->dependency());
	}//end testTheDependencyIsTheKeyBeforeTheFirstColon()

	/**
	 * The retry delay is never below one second, in the getter and the
	 * sentence alike.
	 *
	 * @return void
	 */
	public function testTheRetryDelayIsAtLeastOneSecond(): void {
		$soon = new DependencyUnavailableException('http:api.example.nl', 0);
		$late = new DependencyUnavailableException('solr', 45);

		$this->assertSame(1, $soon->retryAfter());
		$this->assertSame('The http dependency is not answering. Try again in 1 seconds.', $soon->getMessage());
		$this->assertSame('http:api.example.nl', $soon->key);
		$this->assertSame(45, $late->retryAfter());
		$this->assertSame('The solr dependency is not answering. Try again in 45 seconds.', $late->getMessage());
	}//end testTheRetryDelayIsAtLeastOneSecond()

	/**
	 * A refused upsert answers its status, body and headers; the message is
	 * the body's error, or a fixed sentence when the body has none.
	 *
	 * @return void
	 */
	public function testARefusedUpsertAnswersWhatItWasGiven(): void {
		$previous = new RuntimeException('two rows match');
		$refusal  = new UpsertOnKeyException(409, ['error' => 'The key matches more than one object.'], ['X-Match-Count' => '2'], $previous);

		$this->assertSame(409, $refusal->getStatusCode());
		$this->assertSame(['error' => 'The key matches more than one object.'], $refusal->getBody());
		$this->assertSame(['X-Match-Count' => '2'], $refusal->getHeaders());
		$this->assertSame('The key matches more than one object.', $refusal->getMessage());
		$this->assertSame($previous, $refusal->getPrevious());

		$bare = new UpsertOnKeyException(503, []);

		$this->assertSame('The upsert was refused.', $bare->getMessage());
		$this->assertSame([], $bare->getHeaders());
	}//end testARefusedUpsertAnswersWhatItWasGiven()
}//end class
