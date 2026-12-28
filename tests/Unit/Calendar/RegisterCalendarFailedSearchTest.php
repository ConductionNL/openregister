<?php

/**
 * RegisterCalendar: a search that fails outside a register's own query is
 * logged and answered with no events.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Calendar
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarDefinition;
use OCA\OpenRegister\Calendar\CalendarEventTransformer;
use OCA\OpenRegister\Calendar\RegisterCalendar;
use OCA\OpenRegister\Calendar\RegisterCalendarSources;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

/**
 * @covers \OCA\OpenRegister\Calendar\RegisterCalendar
 * @uses   \OCA\OpenRegister\Calendar\CalendarDefinition
 * @uses   \OCA\OpenRegister\Calendar\CalendarSearchQuery
 * @uses   \OCA\OpenRegister\Calendar\CalendarSearchCriteria
 * @uses   \OCA\OpenRegister\Calendar\CalendarSearchPage
 * @uses   \OCA\OpenRegister\Calendar\RegisterCalendarSources
 * @uses   \OCA\OpenRegister\Calendar\VeventComponents
 * @uses   \OCA\OpenRegister\Db\JsonArrayColumn
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\Register\RegisterSchemaIds
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
class RegisterCalendarFailedSearchTest extends TestCase {

	/**
	 * A timerange bound that cannot be turned into text fails the whole search: logged, no events.
	 *
	 * @return void
	 */
	public function testAFailingSearchIsLoggedAndAnsweredEmpty(): void {
		$schema = new Schema();
		$schema->setId(42);
		$register = new Register();
		$register->setId(7);
		$register->setSchemas([42]);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);
		$magic = $this->createMock(MagicMapper::class);
		$magic->expects($this->never())->method('findAllInRegisterSchemaTable');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[RegisterCalendar] Search failed: unreadable bound',
			$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) instanceof RuntimeException)
		);

		$calendar = new RegisterCalendar(
			new CalendarDefinition($schema, ['enabled' => true, 'dtstart' => 'startdatum', 'titleTemplate' => '{naam}']),
			'principals/users/admin',
			new RegisterCalendarSources(
				new SchemaCatalog($registers, $this->createMock(SchemaMapper::class), $magic),
				$this->createMock(CalendarEventTransformer::class),
				$logger
			)
		);

		$bound = new class implements Stringable {
			/**
			 * Refuse to become text.
			 *
			 * @return string
			 */
			public function __toString(): string {
				throw new RuntimeException('unreadable bound');
			}//end __toString()
		};

		$this->assertSame([], $calendar->search('', [], ['timerange' => ['start' => $bound]], 10, 0));
	}//end testAFailingSearchIsLoggedAndAnsweredEmpty()
}//end class
