<?php

/**
 * MagicMapper's typed search is one timed select, and the deprecated searchObjects() wrapper adds no second one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

/**
 * The timing of a search lives in searchBy(), so a caller that moves off searchObjects() keeps it.
 */
#[CoversClass(MagicMapper::class)]
#[UsesClass(MagicSearchRequest::class)]
final class MagicMapperTimedSearchTest extends TestCase {

	/**
	 * The operations the timer saw.
	 *
	 * @var list<string>
	 */
	private array $measured = [];

	/**
	 * A mapper whose timer records each operation and answers without running the query.
	 *
	 * @param array<int, mixed> $answer What the timed search answers.
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $answer): MagicMapper {
		$mapper = $this->getMockBuilder(className: MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();

		$timer = new class($this->measured, $answer) implements QueryTimerInterface {
			/**
			 * @param list<string>      $measured Receives each operation.
			 * @param array<int, mixed> $answer   The answer instead of running the query.
			 */
			public function __construct(private array &$measured, private array $answer) {
			}

			/**
			 * Record the operation and answer without running the query.
			 *
			 * @param string        $operation The operation.
			 * @param callable      $run       The query, not run.
			 * @param callable|null $table     The table name, not read.
			 *
			 * @return mixed The answer.
			 */
			public function measure(string $operation, callable $run, ?callable $table=null): mixed {
				$this->measured[] = $operation;
				return $this->answer;
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($timer);
		(new ReflectionProperty(MagicMapper::class, 'container'))->setValue($mapper, $container);

		return $mapper;
	}//end mapper()

	/**
	 * The typed search is measured as one select, and its answer is what the timed run gives.
	 *
	 * @return void
	 */
	public function testTheTypedSearchIsOneTimedSelect(): void {
		$answer = ['a', 'b'];

		$result = $this->mapper(answer: $answer)->searchBy(search: new MagicSearchRequest(query: ['@self' => ['register' => 1]]), _rbac: false);

		$this->assertSame(expected: $answer, actual: $result);
		$this->assertSame(expected: ['select'], actual: $this->measured);
	}//end testTheTypedSearchIsOneTimedSelect()

	/**
	 * The deprecated wrapper reaches the same timed select, once, not twice.
	 *
	 * @return void
	 */
	public function testTheWrapperIsTimedOnceThroughTheTypedSearch(): void {
		$answer = ['a'];

		$result = $this->mapper(answer: $answer)->searchObjects(query: ['@self' => ['register' => 1]], ids: ['u-1']);

		$this->assertSame(expected: $answer, actual: $result);
		$this->assertSame(expected: ['select'], actual: $this->measured);
	}//end testTheWrapperIsTimedOnceThroughTheTypedSearch()
}//end class
