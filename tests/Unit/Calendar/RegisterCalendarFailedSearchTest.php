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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

/**
 */
#[CoversClass(\OCA\OpenRegister\Calendar\RegisterCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\CalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\CalendarSearchQuery::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\RegisterCalendarSources::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\VeventComponents::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\CalendarSearchCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Calendar\CalendarSearchPage::class)]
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
