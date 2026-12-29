<?php

/**
 * The views section of a user migration: the archive's views.json, pinned, and
 * Search's own section writing exactly the rows the migrator writes today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @spec openspec/specs/platform-user-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PersonalStateSectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\PersonalViews;
use OCA\OpenRegister\Search\Service\ViewPersonalState;
use OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateRestore;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * REQ-PUM-001 and REQ-PUM-002, for the views section.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewPersonalState::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateWatchImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStatePreferenceImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\RegisterReferences::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateStores::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\PersonalViews::class)]
final class ViewPersonalStateGoldenTest extends TestCase {

	/**
	 * The archive's views.json for the rows below, byte for byte.
	 *
	 * @var string
	 */
	private const GOLDEN = __DIR__ . '/fixtures/personal-state-views.json';

	/**
	 * The views table rows alice owns, as the database answers them.
	 *
	 * @var list<array<string, mixed>>
	 */
	private const ROWS = [
		[
			'id' => 4,
			'name' => 'Mijn open zaken',
			'description' => 'Alles wat op mij wacht',
			'owner' => 'alice',
			'is_public' => 1,
			'is_default' => 1,
			'query' => '{"registers":[3],"schemas":["9"],"filters":{"status":"open"}}',
			'presentation' => '{"type":"table","columns":["titel","status"]}',
			'shared_with' => '[{"group":"team-a"}]',
			'favored_by' => '["bob"]',
		],
		[
			'id' => 11,
			'name' => 'Oud register',
			'description' => null,
			'owner' => 'alice',
			'is_public' => 0,
			'is_default' => 0,
			'query' => '{"registers":[77],"search":"vergunning"}',
			'presentation' => null,
			'shared_with' => null,
			'favored_by' => null,
		],
	];

	/** @var RegisterMapperInterface&MockObject */
	private RegisterMapperInterface $registers;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var ViewMapperInterface&MockObject */
	private ViewMapperInterface $views;

	/**
	 * Files the migrator wrote to the export.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	protected function setUp(): void {
		// This instance knows register 3 as "zaken" and schema 9 as "zaak"; nothing else.
		$register = new Register();
		$register->setId(3);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('zaak');

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('find')->willReturnCallback(
			static function (string|int $id) use ($register): Register {
				if (in_array((string)$id, ['3', 'zaken'], true) === true) {
					return $register;
				}

				throw new DoesNotExistException('no register ' . $id);
			}
		);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($schema): Schema {
				if (in_array((string)$id, ['9', 'zaak'], true) === true) {
					return $schema;
				}

				throw new DoesNotExistException('no schema ' . $id);
			}
		);
		$this->views = $this->createMock(ViewMapperInterface::class);
	}//end setUp()

	/**
	 * A database answering the given rows from the views table, asked by owner, and no rows from any other table.
	 *
	 * @param list<array<string, mixed>> $rows The rows of the views table.
	 */
	private function db(array $rows): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, mixed $value): string => $column . ' = ' . $value);

		$table = '';
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnCallback(
			static function (string $from) use ($qb, &$table): IQueryBuilder {
				$table = $from;
				return $qb;
			}
		);
		$qb->method('where')->willReturnCallback(
			function (string $condition) use ($qb, &$table): IQueryBuilder {
				if ($table === ViewPersonalState::TABLE) {
					$this->assertSame('owner = :alice', $condition);
				}

				return $qb;
			}
		);
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => ':' . $value);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$table, $rows): IResult {
				$answer = [];
				if ($table === ViewPersonalState::TABLE) {
					$answer = $rows;
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$answer, false]);

				return $result;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}//end db()

	private function section(?IDBConnection $db = null): ViewPersonalState {
		return new ViewPersonalState(
			db: ($db ?? $this->db(rows: self::ROWS)),
			views: $this->views,
			registers: $this->registers,
			schemas: $this->schemas
		);
	}//end section()

	/**
	 * Encode as the migrator writes an archive file.
	 *
	 * @param array<mixed> $data The data.
	 */
	private static function json(array $data): string {
		return json_encode($data, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
	}//end json()

	/**
	 * The golden: today's migrator writes exactly this views.json for these rows.
	 */
	public function testTheMigratorsViewsArchiveIsPinned(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$stores = new PersonalStateStores(
			reader: new PersonalStateReader(db: $this->db(rows: self::ROWS)),
			references: new RegisterReferences(registers: $this->registers, schemas: $this->schemas),
			follows: $this->createMock(ObjectFollowsInterface::class),
			views: new PersonalViews(db: $this->db(rows: self::ROWS), views: $this->views)
		);
		$migrator = new PersonalStateMigrator(
			stores: $stores,
			restore: new PersonalStateRestore(stores: $stores),
			l10n: $l10n
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$destination = $this->createMock(IExportDestination::class);
		$destination->method('addFileContents')->willReturnCallback(
			function (string $path, string $content): void {
				$this->written[$path] = $content;
			}
		);

		// Only the views read reaches the rows; every other read of the reader answers none.
		$migrator->export($user, $destination, new BufferedOutput());

		$this->assertStringEqualsFile(self::GOLDEN, $this->written[PersonalStateMigrator::VIEWS]);
	}//end testTheMigratorsViewsArchiveIsPinned()

	/**
	 * Search's section writes the same rows, so the migrator can switch to it without the archive changing.
	 */
	public function testTheSectionExportsExactlyTheArchivedRows(): void {
		$section = $this->section();

		$this->assertInstanceOf(PersonalStateSectionInterface::class, $section);
		$this->assertStringEqualsFile(self::GOLDEN, self::json(data: $section->export(userId: 'alice')));
	}//end testTheSectionExportsExactlyTheArchivedRows()

	/**
	 * Nobody is no one's owner: an empty user id reads nothing.
	 */
	public function testAnEmptyUserExportsNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->assertSame([], $this->section(db: $db)->export(userId: ''));
	}//end testAnEmptyUserExportsNothing()

	/**
	 * A restored view arrives private, owned by the user, its slugs back to local ids.
	 */
	public function testARowIsRestoredPrivateWithLocalIds(): void {
		$stored = null;
		$this->views->expects($this->once())->method('insert')->willReturnCallback(
			static function (View $view) use (&$stored): View {
				$stored = $view;
				return $view;
			}
		);
		$row = json_decode((string)file_get_contents(self::GOLDEN), true)[0];

		$this->assertTrue($this->section()->restore(userId: 'carol', row: $row));
		$this->assertInstanceOf(View::class, $stored);
		$this->assertSame('Mijn open zaken', $stored->getName());
		$this->assertSame('Alles wat op mij wacht', $stored->getDescription());
		$this->assertSame('carol', $stored->getOwner());
		$this->assertFalse($stored->getIsPublic());
		$this->assertTrue($stored->getIsDefault());
		$this->assertSame(['registers' => ['3'], 'schemas' => ['9'], 'filters' => ['status' => 'open']], $stored->getQuery());
		$this->assertSame(['type' => 'table', 'columns' => ['titel', 'status']], $stored->getPresentation());
	}//end testARowIsRestoredPrivateWithLocalIds()

	/**
	 * A view naming a register this instance does not hold is not restored; nothing is created for it.
	 */
	public function testARowNamingAMissingRegisterIsNotRestored(): void {
		$this->views->expects($this->never())->method('insert');
		$row = json_decode((string)file_get_contents(self::GOLDEN), true)[1];

		$this->assertFalse($this->section()->restore(userId: 'carol', row: $row));
	}//end testARowNamingAMissingRegisterIsNotRestored()

	/**
	 * A view whose register reference is not a slug (a nested value) is not restored; nothing is created for it.
	 */
	public function testARowWhoseReferenceIsNotASlugIsNotRestored(): void {
		$this->views->expects($this->never())->method('insert');

		$this->assertFalse($this->section()->restore(userId: 'carol', row: ['name' => 'Los', 'query' => ['registers' => [['slug' => 'zaken']]]]));
	}//end testARowWhoseReferenceIsNotASlugIsNotRestored()

	/**
	 * A view the store refuses is reported as not restored.
	 */
	public function testARowTheStoreRefusesIsNotRestored(): void {
		$this->views->method('insert')->willThrowException(new RuntimeException('duplicate'));

		$this->assertFalse($this->section()->restore(userId: 'carol', row: ['name' => 'Los', 'query' => ['search' => 'x']]));
	}//end testARowTheStoreRefusesIsNotRestored()

	/**
	 * Fields of the wrong type restore as their defaults: no query, no presentation, no description, not default.
	 */
	public function testARowWithMistypedFieldsRestoresTheirDefaults(): void {
		$stored = null;
		$this->views->expects($this->once())->method('insert')->willReturnCallback(
			static function (View $view) use (&$stored): View {
				$stored = $view;
				return $view;
			}
		);

		$row = ['query' => 'x', 'presentation' => 'y', 'description' => 5, 'isDefault' => 'yes'];

		$this->assertTrue($this->section()->restore(userId: 'carol', row: $row));
		$this->assertInstanceOf(View::class, $stored);
		$this->assertSame('', $stored->getName());
		$this->assertNull($stored->getDescription());
		$this->assertSame([], $stored->getQuery());
		$this->assertNull($stored->getPresentation());
		$this->assertFalse($stored->getIsDefault());
		$this->assertFalse($stored->getIsPublic());
	}//end testARowWithMistypedFieldsRestoresTheirDefaults()
}//end class
