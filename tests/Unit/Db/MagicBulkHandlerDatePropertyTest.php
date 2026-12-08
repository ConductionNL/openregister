<?php

/**
 * A bulk write stores `date` / `date-time` properties the way a single write does.
 *
 * Before, the bulk path passed an ISO 8601 property value straight to its
 * DATETIME column, which MySQL and MariaDB refuse (SQLSTATE 22007), so every
 * bulk write of such a property failed there.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class MagicBulkHandlerDatePropertyTest extends TestCase {

	/**
	 * Run the handler's date normalisation for one value.
	 *
	 * @param mixed $value  The property value.
	 * @param mixed $format The property's format.
	 *
	 * @return mixed The value the bulk path would store.
	 */
	private function normalise(mixed $value, mixed $format): mixed {
		$handler = new MagicBulkHandler(
			db: $this->createMock(IDBConnection::class),
			logger: $this->createMock(LoggerInterface::class),
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			dateTimeNormalizer: new DateTimeNormalizer(logger: $this->createMock(LoggerInterface::class)),
			config: $this->createMock(IConfig::class)
		);
		$method = new ReflectionMethod(MagicBulkHandler::class, 'normalisePropertyDate');

		return $method->invoke($handler, $value, $format);
	}//end normalise()

	public function testAnIsoDateTimeIsStoredInTheDatabaseFormat(): void {
		$this->assertSame('2026-12-07 11:18:19', $this->normalise('2026-12-07T11:18:19+00:00', 'date-time'));
	}

	public function testADateTimeOffsetIsAppliedBeforeStoring(): void {
		$this->assertSame('2026-10-19 22:00:00', $this->normalise('2026-10-20T00:00:00+02:00', 'date-time'));
	}

	public function testADateKeepsItsCalendarDay(): void {
		$this->assertSame('2026-10-20 00:00:00', $this->normalise('2026-10-20T00:00:00+02:00', 'date'));
	}

	public function testADateTimeObjectIsStoredInTheDatabaseFormat(): void {
		$moment = new DateTimeImmutable('2026-12-07 12:18:19', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2026-12-07 11:18:19', $this->normalise($moment, 'date-time'));
	}

	public function testOtherFormatsAndValuesPassThrough(): void {
		$this->assertSame('2026-12-07T11:18:19+00:00', $this->normalise('2026-12-07T11:18:19+00:00', null));
		$this->assertSame('not a date', $this->normalise('not a date', 'email'));
		$this->assertNull($this->normalise(null, 'date-time'));
		$this->assertSame(['a'], $this->normalise(['a'], 'date-time'));
	}
}//end class
