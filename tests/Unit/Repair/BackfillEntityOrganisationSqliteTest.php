<?php

/**
 * BackfillEntityOrganisation against migrated SQLite tables: which entities get which organisation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\BackfillEntityOrganisation;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An entity found only in one organisation's chunks gets that organisation; any other entity stays as it is.
 */
class BackfillEntityOrganisationSqliteTest extends TestCase {
	private MigratedSqliteDatabase $database;

	private int $relationId = 0;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_entities', 'openregister_entity_relations', 'openregister_chunks']);
	}

	private function chunk(int $id, ?string $organisation): void {
		$this->database->insert('openregister_chunks', [
			'id' => $id, 'uuid' => 'chunk-' . $id, 'source_type' => 'file', 'source_id' => $id, 'text_content' => 'tekst',
			'organisation' => $organisation, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00',
		]);
	}

	private function entity(int $id, ?string $organisation = null): void {
		$this->database->insert('openregister_entities', [
			'id' => $id, 'uuid' => 'entity-' . $id, 'type' => 'person', 'value' => 'Jan ' . $id, 'category' => 'personal_data',
			'organisation' => $organisation, 'detected_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00',
		]);
	}

	private function foundIn(int $entity, int $chunk): void {
		$this->database->insert('openregister_entity_relations', [
			'id' => ++$this->relationId, 'entity_id' => $entity, 'chunk_id' => $chunk, 'detection_method' => 'regex', 'created_at' => '2026-12-01 10:00:00',
		]);
	}

	/**
	 * @return array<int, string|null> Each entity's organisation by id.
	 */
	private function organisations(): array {
		$rows = $this->database->connection()->fetchAllAssociative('SELECT id, organisation FROM openregister_entities ORDER BY id');
		return array_column($rows, 'organisation', 'id');
	}

	public function testAnEntityFoundInOneOrganisationGetsIt(): void {
		$this->chunk(1, 'org-a');
		$this->chunk(2, 'org-a');
		$this->chunk(3, 'org-b');
		$this->chunk(4, null);

		$this->entity(10);
		$this->foundIn(10, 1);
		$this->foundIn(10, 2);
		$this->entity(11);
		$this->foundIn(11, 3);
		$this->foundIn(11, 4);
		$this->entity(12);
		$this->foundIn(12, 1);
		$this->foundIn(12, 3);
		$this->entity(13);
		$this->foundIn(13, 4);
		$this->entity(14, 'org-c');
		$this->foundIn(14, 1);
		$this->entity(15);
		$this->entity(16, 'org-d');
		$this->foundIn(16, 1);
		$this->foundIn(16, 3);

		$info = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$info): void {
			$info[] = $message;
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new BackfillEntityOrganisation($this->database->idbConnection(), $logger))->run($output);

		$this->assertSame(
			[10 => 'org-a', 11 => 'org-b', 12 => null, 13 => null, 14 => 'org-c', 15 => null, 16 => 'org-d'],
			$this->organisations(),
			'one organisation stamps; two, none, or an organisation already set do not, and a set one is not counted'
		);
		$this->assertSame(
			['Entity organisation: 2 entities stamped; 3 without one stay with administrators (1 found in more than one organisation).'],
			$info
		);
	}

	public function testASecondRunStampsNothingMore(): void {
		$this->chunk(1, 'org-a');
		$this->entity(10);
		$this->foundIn(10, 1);
		$repair = new BackfillEntityOrganisation($this->database->idbConnection(), $this->createMock(LoggerInterface::class));
		$repair->run($this->createMock(IOutput::class));

		$info = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$info): void {
			$info[] = $message;
		});
		$repair->run($output);

		$this->assertSame([10 => 'org-a'], $this->organisations());
		$this->assertSame(['Entity organisation: 0 entities stamped; 0 without one stay with administrators (0 found in more than one organisation).'], $info);
	}
}
