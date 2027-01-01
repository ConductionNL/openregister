<?php

/**
 * An unrecognised object write failure keeps database text out of the answer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Exception;
use OCA\OpenRegister\Controller\Support\WriteFailureAnswer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableBusyException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The answer to a write no route recognises.
 */
class WriteFailureAnswerTest extends TestCase {

	private const SQL = 'SQLSTATE[42703]: Undefined column: column "_owner_1" of relation "oc_openregister_table_7_9" does not exist';

	/**
	 * A refusal without a database error keeps its 403 and its message.
	 *
	 * @return void
	 */
	public function testAPlainRefusalKeepsItsMessage(): void {
		$response = (new WriteFailureAnswer(logger: new NullLogger()))->respond(exception: new Exception(message: 'You may not create objects here.'));

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'You may not create objects here.'], $response->getData());
	}//end testAPlainRefusalKeepsItsMessage()

	/**
	 * A database error wrapped in another exception answers without its SQL, and the log keeps it.
	 *
	 * @return void
	 */
	public function testAWrappedDatabaseErrorAnswersWithoutItsText(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$failure = new Exception(message: 'Failed to insert object: ' . self::SQL, previous: new PDOException(message: self::SQL));

		$response = (new WriteFailureAnswer(logger: $logger))->respond(exception: $failure);
		$body     = (string)json_encode(value: $response->getData());

		$this->assertSame(500, $response->getStatus());
		$this->assertStringNotContainsString('SQLSTATE', $body);
		$this->assertStringNotContainsString('oc_openregister_table', $body);
	}//end testAWrappedDatabaseErrorAnswersWithoutItsText()

	/**
	 * Each database failure with the status it answers: never the 403 of a refusal.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function databaseFailures(): array {
		return [
			'a PostgreSQL unique violation' => ['SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "x_uuid_key"', 409],
			'a MySQL duplicate entry' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'a' for key 'uuid'", 409],
			'a not-null violation' => ['SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "x"', 409],
			'a deadlock' => ['SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected', 503],
			'a serialization failure' => ['SQLSTATE[40001]: Serialization failure', 503],
			'a lock not available' => ['SQLSTATE[55P03]: Lock not available', 503],
			'an aborted transaction' => ['SQLSTATE[25P02]: In failed sql transaction: 7 ERROR:  current transaction is aborted', 500],
			'a missing column' => [self::SQL, 500],
		];
	}//end databaseFailures()

	/**
	 * A database failure answers 409, 503 or 500 by its SQLSTATE.
	 *
	 * @param string $message The driver's message.
	 * @param int    $status  The status it answers.
	 *
	 * @return void
	 */
	#[DataProvider('databaseFailures')]
	public function testADatabaseFailureAnswersByItsSqlState(string $message, int $status): void {
		$failure = new Exception(message: 'Failed to insert object', previous: new PDOException(message: $message));

		$response = (new WriteFailureAnswer(logger: new NullLogger()))->respond(exception: $failure);

		$this->assertSame($status, $response->getStatus());
		$this->assertStringNotContainsString('SQLSTATE', (string)json_encode(value: $response->getData()));
	}//end testADatabaseFailureAnswersByItsSqlState()

	/**
	 * A wrapper that kept only the driver's message is still answered as a database failure.
	 *
	 * The report in openregister#16731 got a 403 carrying this text, table name and row values included.
	 *
	 * @return void
	 */
	public function testAnSqlStateWithoutItsDriverExceptionIsNotHandedOut(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$failure = new Exception(
			message: 'An exception occurred while executing a query: SQLSTATE[23502]: Not null violation: 7 ERROR:  null value in column "slug" of relation "oc_openregister_table_34_34" violates not-null constraint'
		);

		$response = (new WriteFailureAnswer(logger: $logger))->respond(exception: $failure);
		$body     = (string)json_encode(value: $response->getData());

		$this->assertSame(409, $response->getStatus());
		$this->assertStringNotContainsString('SQLSTATE', $body);
		$this->assertStringNotContainsString('oc_openregister_table', $body);
	}//end testAnSqlStateWithoutItsDriverExceptionIsNotHandedOut()

	/**
	 * A PostgreSQL duplicate answers the duplicate sentence, not the generic one.
	 *
	 * @return void
	 */
	public function testAPostgresDuplicateNamesTheDuplicate(): void {
		$failure = new Exception(
			message: 'Failed to insert object',
			previous: new PDOException(message: 'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "x_uuid_key"')
		);

		$response = (new WriteFailureAnswer(logger: new NullLogger()))->respond(exception: $failure);

		$this->assertSame(['error' => 'This object already exists. Please check your input and try again.'], $response->getData());
	}//end testAPostgresDuplicateNamesTheDuplicate()

	/**
	 * A retryable Doctrine failure answers 503 with Retry-After, whatever its message.
	 *
	 * @return void
	 */
	public function testARetryableDoctrineFailureAnswersBusy(): void {
		$deadlock = new DeadlockException(new PdoDriverException('deadlock'), null);

		$response = (new WriteFailureAnswer(logger: new NullLogger()))->respond(exception: new Exception(message: 'save', previous: $deadlock));

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('1', $response->getHeaders()['Retry-After']);
	}//end testARetryableDoctrineFailureAnswersBusy()

	/**
	 * A table another request is still building answers 503 with Retry-After.
	 *
	 * @return void
	 */
	public function testATableStillBeingBuiltAnswersBusy(): void {
		$failure = new Exception(message: 'Failed to create/update table', previous: new MagicTableBusyException('building'));

		$response = (new WriteFailureAnswer(logger: new NullLogger()))->respond(exception: $failure);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('1', $response->getHeaders()['Retry-After']);
		$this->assertSame(['error' => 'The object could not be saved because the database is busy. Please try again.'], $response->getData());
	}//end testATableStillBeingBuiltAnswersBusy()
}//end class
