<?php

/**
 * SelectionListSeeder when the selectielijst register cannot be read: a register or schema that is gone
 * refuses every entry as unconfigured, and a register whose rows cannot be read is seeded as empty.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstStorage;
use OCA\OpenRegister\Service\Archival\SelectionListSeeder;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

#[CoversClass(\OCA\OpenRegister\Service\Archival\SelectionListSeeder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\SelectielijstStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RowWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\SeedRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\SeededRow::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SelectionListSeederReadFailuresTest extends TestCase {

	/**
	 * Warnings the seeder logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Rows written.
	 *
	 * @var int
	 */
	private int $writes = 0;

	/**
	 * A seeder over a configured register 4 / schema 6.
	 *
	 * @param RegisterMapper $registers The register source.
	 * @param MagicMapper    $tables    The row source.
	 *
	 * @return SelectionListSeeder The seeder.
	 */
	private function seeder(RegisterMapper $registers, MagicMapper $tables): SelectionListSeeder {
		$settings = $this->createMock(ObjectRetentionHandler::class);
		$settings->method('getArchivalSettingsOnly')->willReturn(['selectielijstRegister' => 4, 'selectielijstSchema' => 6]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(new Schema());

		$writer = $this->createMock(ObjectWriterInterface::class);
		$writer->method('save')->willReturnCallback(
			SaveObjectArgs::callback(callback: function ($register, $schema, array $data, ?string $uuid = null): ObjectEntity {
				$this->writes++;
				$row = new ObjectEntity();
				$row->setUuid('row-' . $this->writes);
				$row->setObject($data);
				return $row;
			})
		);

		$logger = new class($this->warnings) extends AbstractLogger {
			/**
			 * @param array<int, string> $lines Where the lines go.
			 */
			public function __construct(private array &$lines) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|Stringable    $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = $level . ': ' . $message;
			}
		};

		return new SelectionListSeeder(
			storage: new SelectielijstStorage(settings: $settings, catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $tables), writer: $writer),
			logger: $logger
		);
	}//end seeder()

	/**
	 * The row source.
	 *
	 * @return MagicMapper The double; only findAllListed is replaced.
	 */
	private function tables(): MagicMapper {
		return $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['findAllListed'])->getMock();
	}//end tables()

	/**
	 * A configured register that is gone refuses every entry as unconfigured, writes nothing and says why in the log.
	 *
	 * @return void
	 */
	public function testAGoneRegisterRefusesEveryEntry(): void {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException(new RuntimeException('register 4 does not exist'));
		$tables = $this->tables();
		$tables->expects($this->never())->method('findAllListed');

		$result = $this->seeder(registers: $registers, tables: $tables)->seed(
			entries: ['2.1' => ['retentionYears' => 10, 'action' => 'vernietigen'], ['category' => '19.1', 'action' => 'bewaren']],
			appId: 'decidiq'
		);

		$this->assertSame(0, $result['created']);
		$this->assertSame(['2.1', '19.1'], array_column($result['failed'], 'category'));
		$this->assertStringContainsString('No selectielijst register and schema are configured', $result['failed'][0]['reason']);
		$this->assertSame(0, $this->writes);
		$this->assertSame(['warning: [SelectionListSeeder] The selectielijst register or schema is gone: register 4 does not exist'], $this->warnings);
	}//end testAGoneRegisterRefusesEveryEntry()

	/**
	 * A register whose rows cannot be read is seeded as if empty, and the read failure is logged.
	 *
	 * @return void
	 */
	public function testUnreadableRowsAreSeededAsEmpty(): void {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn(new Register());
		$tables = $this->tables();
		$tables->expects($this->once())->method('findAllListed')->willThrowException(new RuntimeException('table is locked'));

		$result = $this->seeder(registers: $registers, tables: $tables)->seed(
			entries: [['category' => '2.1', 'retentionYears' => 10, 'action' => 'vernietigen']],
			appId: 'decidiq'
		);

		$this->assertSame(1, $result['created']);
		$this->assertSame([], $result['failed']);
		$this->assertSame(1, $this->writes);
		$this->assertSame(['warning: [SelectionListSeeder] Could not read the selectielijst: table is locked'], $this->warnings);
	}//end testUnreadableRowsAreSeededAsEmpty()
}//end class
