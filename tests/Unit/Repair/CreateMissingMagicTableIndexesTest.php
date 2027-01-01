<?php

/**
 * CreateMissingMagicTableIndexes indexes every existing magic table once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Repair\CreateMissingMagicTableIndexes;
use OCA\OpenRegister\Repair\Support\MagicTableIndexTargets;
use OCA\OpenRegister\Repair\Support\RepairRuntime;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The walk, the marker that makes it run once, and a table that cannot be indexed.
 */
final class CreateMissingMagicTableIndexesTest extends TestCase {

	/**
	 * The app config values the step wrote.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The tables the step asked to index, by name.
	 *
	 * @var list<string>
	 */
	private array $indexed = [];

	/**
	 * A step over two tables; the table named in $failing throws.
	 *
	 * @param string|null $failing  The table whose indexing throws.
	 * @param bool        $unlisted Whether listing the tables throws.
	 *
	 * @return CreateMissingMagicTableIndexes
	 */
	private function step(?string $failing = null, bool $unlisted = false): CreateMissingMagicTableIndexes {
		$targets = [];
		foreach (['openregister_table_1_2', 'openregister_table_1_3'] as $table) {
			$schema = new Schema();
			$schema->setSlug($table);
			$targets[] = new MagicTableTarget(register: new Register(), schema: $schema, tableName: $table);
		}

		$selection = $this->createMock(MagicTableSelection::class);
		$selection->method('registers')->willReturn([]);
		$selection->method('schemas')->willReturn([]);
		if ($unlisted === true) {
			$selection->method('tables')->willThrowException(new RuntimeException('registers table missing'));
		} else {
			$selection->method('tables')->willReturn($targets);
		}

		$tables = $this->createMock(ObjectTablesInterface::class);
		$tables->method('createMissingIndexes')->willReturnCallback(
			function (Register $register, Schema $schema) use ($failing): bool {
				if ($schema->getSlug() === $failing) {
					throw new RuntimeException('no such column');
				}

				$this->indexed[] = (string)$schema->getSlug();
				return true;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		return new CreateMissingMagicTableIndexes(new MagicTableIndexTargets($selection, $tables), new RepairRuntime($appConfig, $this->createMock(LoggerInterface::class)));
	}//end step()

	/**
	 * Every table is indexed, the marker is set, and the next upgrade skips the walk.
	 *
	 * @return void
	 */
	public function testEveryTableIsIndexedOnce(): void {
		$this->step()->run(output: $this->createMock(IOutput::class));
		$this->assertSame(['openregister_table_1_2', 'openregister_table_1_3'], $this->indexed);
		$this->assertSame(CreateMissingMagicTableIndexes::INDEX_SET, $this->config[CreateMissingMagicTableIndexes::DONE_KEY]);

		$this->step()->run(output: $this->createMock(IOutput::class));
		$this->assertCount(2, $this->indexed);
	}//end testEveryTableIsIndexedOnce()

	/**
	 * A table that cannot be indexed is reported and skipped; the walk runs again on the next upgrade.
	 *
	 * @return void
	 */
	public function testATableThatFailsLeavesTheWalkToRunAgain(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('no such column'));

		$this->step(failing: 'openregister_table_1_2')->run(output: $output);

		$this->assertSame(['openregister_table_1_3'], $this->indexed);
		$this->assertArrayNotHasKey(CreateMissingMagicTableIndexes::DONE_KEY, $this->config);
	}//end testATableThatFailsLeavesTheWalkToRunAgain()

	/**
	 * When the object tables cannot be listed, the step warns, indexes nothing and leaves the walk to the
	 * next upgrade.
	 *
	 * @return void
	 */
	public function testAnUnlistableSetOfTablesIsReportedAndRetried(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not list the object tables: registers table missing');

		$this->step(unlisted: true)->run(output: $output);

		$this->assertSame([], $this->indexed);
		$this->assertArrayNotHasKey(CreateMissingMagicTableIndexes::DONE_KEY, $this->config);
	}//end testAnUnlistableSetOfTablesIsReportedAndRetried()

	/**
	 * The step's name as occ and the admin UI show it.
	 *
	 * @return void
	 */
	public function testNameDescribesTheStep(): void {
		$this->assertSame('Create the indexes existing object tables are missing', $this->step()->getName());
	}//end testNameDescribesTheStep()
}//end class
