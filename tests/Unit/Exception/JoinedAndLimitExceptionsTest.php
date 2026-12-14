<?php

/**
 * Twelve more refusals: five that join their errors into one sentence, a
 * draft conflict, two rate limits, a tenant status, a promotion, a DBAL
 * object source and a coded value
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

use OCA\OpenRegister\Exception\CodedValueException;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCA\OpenRegister\Kernel\Contracts\PromotionRefusedException;
use OCA\OpenRegister\Middleware\AuthRateLimitExceededException;
use OCA\OpenRegister\Middleware\TenantStatusException;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Service\Calculation\CalculationDeclarationException;
use OCA\OpenRegister\Service\Decision\ReviewDeclarationException;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's sentence, status and carried detail, tested on the
 * exception itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class JoinedAndLimitExceptionsTest extends TestCase {

	/**
	 * Refusals that join coded errors, with their prefix.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: bool}>
	 */
	public static function joinedRefusals(): array {
		return [
			'calculation'  => [CalculationDeclarationException::class, 'Invalid calculation declaration: ', true],
			'notification' => [NotificationDeclarationException::class, 'Invalid x-openregister-notifications declaration: ', true],
			'review'       => [ReviewDeclarationException::class, 'Invalid review declaration: ', false],
		];
	}//end joinedRefusals()

	/**
	 * The errors join behind the prefix in order, coded ones with `[code]`,
	 * and come back as given.
	 *
	 * @param class-string $class  The refusal.
	 * @param string       $prefix Its prefix.
	 * @param bool         $coded  Whether each message carries its code.
	 *
	 * @return void
	 */
	#[DataProvider('joinedRefusals')]
	public function testTheErrorsJoinBehindThePrefix(string $class, string $prefix, bool $coded): void {
		$errors    = [['code' => 'a', 'message' => 'First.'], ['code' => 'b', 'message' => 'Second.']];
		$exception = new $class($errors);
		$expected  = $prefix.'First. Second.';
		if ($coded === true) {
			$expected = $prefix.'[a] First. [b] Second.';
		}

		$this->assertSame($expected, $exception->getMessage());
		$this->assertSame($errors, $exception->getErrors());
	}//end testTheErrorsJoinBehindThePrefix()

	/**
	 * Timeline and pack refusals join plain strings with a semicolon; the
	 * pack refusal answers its errors re-indexed.
	 *
	 * @return void
	 */
	public function testPlainErrorListsJoinWithASemicolon(): void {
		$timeline = new TimelineValidationException(['kind is required', 'at is not a date']);

		$this->assertSame('kind is required; at is not a date', $timeline->getMessage());
		$this->assertSame(['kind is required', 'at is not a date'], $timeline->getErrors());

		$pack = new InvalidPackDefinitionException(['steps' => 'steps must be a list', 'name' => 'name is required']);

		$this->assertSame('Invalid migration pack definition: steps must be a list; name is required', $pack->getMessage());
		$this->assertSame(['steps must be a list', 'name is required'], $pack->getErrors());
	}//end testPlainErrorListsJoinWithASemicolon()

	/**
	 * A draft conflict is a 409 naming every conflicting field in order.
	 *
	 * @return void
	 */
	public function testADraftConflictNamesTheFields(): void {
		$conflicts = [['field' => 'titel', 'draft' => 'A', 'published' => 'B'], ['field' => 'status', 'draft' => 'open', 'published' => 'closed']];
		$exception = new DraftConflictException($conflicts);

		$this->assertSame(409, $exception->getCode());
		$this->assertSame('The published object changed the same fields since the draft was made: titel, status.', $exception->getMessage());
		$this->assertSame($conflicts, $exception->getConflicts());
	}//end testADraftConflictNamesTheFields()

	/**
	 * A token over its rate is a 429 naming limit and window; the retry
	 * delay in its details is never negative.
	 *
	 * @return void
	 */
	public function testATokenOverItsRateIsA429(): void {
		$exception = new TokenRateLimitExceededException(100, 60, -5);

		$this->assertSame(429, $exception->getStatusCode());
		$this->assertSame('Rate limit exceeded: this token may make 100 calls per 60 seconds', $exception->getMessage());
		$this->assertSame(['reason' => 'token-rate-limit', 'limit' => 100, 'windowSeconds' => 60, 'retryAfter' => 0], $exception->getDetails());
		$this->assertSame(30, (new TokenRateLimitExceededException(100, 60, 30))->getDetails()['retryAfter']);
	}//end testATokenOverItsRateIsA429()

	/**
	 * A login lockout is a 429 with the moment it lifts, none by default.
	 *
	 * @return void
	 */
	public function testALoginLockoutIsA429(): void {
		$exception = new AuthRateLimitExceededException('Too many attempts.', 1796500000);

		$this->assertSame(429, $exception->getCode());
		$this->assertSame(1796500000, $exception->getLockoutUntil());
		$this->assertSame(0, (new AuthRateLimitExceededException('Too many attempts.'))->getLockoutUntil());
	}//end testALoginLockoutIsA429()

	/**
	 * A tenant status refusal is a 403 by default and names the status.
	 *
	 * @return void
	 */
	public function testATenantStatusRefusalNamesTheStatus(): void {
		$exception = new TenantStatusException('This organisation is suspended.', 'suspended');

		$this->assertSame(403, $exception->getCode());
		$this->assertSame('suspended', $exception->getStatus());
		$this->assertSame(423, (new TenantStatusException('Archived.', 'archived', 423))->getCode());
	}//end testATenantStatusRefusalNamesTheStatus()

	/**
	 * A refused promotion is a 409 by default and answers reason, message
	 * and refusals.
	 *
	 * @return void
	 */
	public function testARefusedPromotionAnswersItsBody(): void {
		$exception = new PromotionRefusedException('drift', 'The target changed since the plan.', [['address' => 'x']]);

		$this->assertSame(409, $exception->statusCode);
		$this->assertSame(
			['error' => 'drift', 'message' => 'The target changed since the plan.', 'refusals' => [['address' => 'x']]],
			$exception->toResponseBody()
		);
		$this->assertSame([], (new PromotionRefusedException('empty', 'Nothing to promote.', statusCode: 422))->refusals);
	}//end testARefusedPromotionAnswersItsBody()

	/**
	 * A DBAL object source failure is a 503 by default; a coded value
	 * refusal is a 422 with its errors.
	 *
	 * @return void
	 */
	public function testSourceAndCodedValueRefusalsCarryTheirStatus(): void {
		$previous = new RuntimeException('connection refused');
		$source   = new DbalObjectSourceException('The external database does not answer.', previous: $previous);

		$this->assertSame(503, $source->getStatusCode());
		$this->assertSame(0, $source->getCode());
		$this->assertSame($previous, $source->getPrevious());
		$this->assertSame(404, (new DbalObjectSourceException('No such table.', 404))->getStatusCode());

		$coded = new CodedValueException('Unknown code.', [['property' => 'land', 'value' => 'XX']]);

		$this->assertSame(422, $coded->getCode());
		$this->assertSame([['property' => 'land', 'value' => 'XX']], $coded->getErrors());
		$this->assertSame([], (new CodedValueException('Unknown code.'))->getErrors());
	}//end testSourceAndCodedValueRefusalsCarryTheirStatus()
}//end class
