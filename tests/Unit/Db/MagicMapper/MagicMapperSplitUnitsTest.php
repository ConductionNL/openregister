<?php

/**
 * The small units MagicMapper's soft delete, failure logs and identifier lookup were split into.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Direct calls of the private helpers split out of larger MagicMapper units.
 */
class MagicMapperSplitUnitsTest extends TestCase {

	/**
	 * A mapper without its constructor, with the given collaborators injected.
	 *
	 * @param array<string, mixed> $properties Private properties to set.
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $properties): MagicMapper {
		$mapper = (new \ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		foreach ($properties as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * Call a private method of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $method The method name.
	 * @param array       $args   The arguments, in order.
	 *
	 * @return mixed The result.
	 */
	private function call(MagicMapper $mapper, string $method, array $args=[]): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invokeArgs($mapper, $args);
	}//end call()

	/**
	 * The bulk soft delete stamps the caller, the reason and a 30 day retention.
	 *
	 * @return void
	 */
	public function testUuidsSoftDeleteMetadataNamesTheCallerReasonAndRetention(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$metadata = json_decode((string) $this->call($this->mapper(['userSession' => $session]), 'uuidsSoftDeleteMetadata'), true);

		$this->assertSame('alice', $metadata['user']);
		$this->assertSame('Bulk soft delete via deleteObjectsByUuids', $metadata['reason']);
		$this->assertSame(30, $metadata['retention']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $metadata['time']);
	}//end testUuidsSoftDeleteMetadataNamesTheCallerReasonAndRetention()

	/**
	 * Without a signed-in user the stamp says "system".
	 *
	 * @return void
	 */
	public function testUuidsSoftDeleteMetadataFallsBackToSystem(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$metadata = json_decode((string) $this->call($this->mapper(['userSession' => $session]), 'uuidsSoftDeleteMetadata'), true);

		$this->assertSame('system', $metadata['user']);
	}//end testUuidsSoftDeleteMetadataFallsBackToSystem()

	/**
	 * A failed batched soft delete is logged as an error with the group and the failure.
	 *
	 * @return void
	 */
	public function testSoftDeleteGroupFailureIsLoggedWithItsGroup(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Batched soft delete UPDATE failed'),
			$this->callback(
				static fn (array $context): bool => $context['registerId'] === 3
					&& $context['schemaId'] === 4
					&& $context['count'] === 2
					&& $context['error'] === 'boom'
			)
		);

		$this->call(
			$this->mapper(['logger' => $logger]),
			'logSoftDeleteGroupFailed',
			[['registerId' => 3, 'schemaId' => 4, 'items' => [1, 2]], new Exception('boom')]
		);
	}//end testSoftDeleteGroupFailureIsLoggedWithItsGroup()

	/**
	 * A failed read before an update is logged as a warning naming the entity.
	 *
	 * @return void
	 */
	public function testStoredReadFailureIsLoggedAsAWarning(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-9');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not read the stored object'),
			$this->callback(
				static fn (array $context): bool => $context['entityUuid'] === 'uuid-9' && $context['exception'] === Exception::class
			)
		);

		$this->call($this->mapper(['logger' => $logger]), 'logStoredReadFailed', [$entity, new Exception('x')]);
	}//end testStoredReadFailureIsLoggedAsAWarning()

	/**
	 * A failed full-row soft delete is logged as an error with the entity's uuid.
	 *
	 * @return void
	 */
	public function testFullRowSoftDeleteFailureIsLoggedWithTheUuid(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-5');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Full-row soft delete failed'),
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'uuid-5' && $context['error'] === 'nope')
		);

		$this->call($this->mapper(['logger' => $logger]), 'logFullRowSoftDeleteFailed', [$entity, new Exception('nope')]);
	}//end testFullRowSoftDeleteFailureIsLoggedWithTheUuid()

	/**
	 * The slug and uri matches each bind their own parameter and keep that order.
	 *
	 * @return void
	 */
	public function testIdentifierTextMatchesBindSlugThenUri(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, string $named): string => $column . '=' . $named);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$bound = [];
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value, int $type) use (&$bound): string {
				$bound[] = [$value, $type];
				return ':p' . count($bound);
			}
		);

		$matches = $this->call($this->mapper([]), 'identifierTextMatches', [$qb, 'my-slug']);

		$this->assertSame(['t._slug=:p1', 't._uri=:p2'], $matches);
		$this->assertSame([['my-slug', IQueryBuilder::PARAM_STR], ['my-slug', IQueryBuilder::PARAM_STR]], $bound);
	}//end testIdentifierTextMatchesBindSlugThenUri()

	/**
	 * Date, datetime and timestamp types are date-time columns; nothing else is.
	 *
	 * @return void
	 */
	public function testIsDateTimeTypeAcceptsOnlyDateAndTimeTypes(): void {
		$mapper = $this->mapper([]);

		foreach (['date', 'datetime', 'timestamp', 'timestamp without time zone'] as $type) {
			$this->assertTrue($this->call($mapper, 'isDateTimeType', [$type]), $type);
		}

		foreach (['varchar', 'text', 'bigint', 'time', ''] as $type) {
			$this->assertFalse($this->call($mapper, 'isDateTimeType', [$type]), $type);
		}
	}//end testIsDateTimeTypeAcceptsOnlyDateAndTimeTypes()

	/**
	 * A failed column-type read is logged as a warning naming the table.
	 *
	 * @return void
	 */
	public function testColumnTypeFailureIsLoggedAsAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to read column types'),
			$this->callback(static fn (array $context): bool => $context['tableName'] === 'oc_t' && $context['error'] === 'gone')
		);

		$this->call($this->mapper(['logger' => $logger]), 'logColumnTypesFailed', ['oc_t', new Exception('gone')]);
	}//end testColumnTypeFailureIsLoggedAsAWarning()

	/**
	 * Recording a folder needs the object's uuid.
	 *
	 * @return void
	 */
	public function testFolderRecordTargetRefusesAnObjectWithoutUuid(): void {
		$entity = new ObjectEntity();

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('without the object uuid');

		$this->call($this->mapper([]), 'folderRecordTarget', [$entity]);
	}//end testFolderRecordTargetRefusesAnObjectWithoutUuid()
}//end class
