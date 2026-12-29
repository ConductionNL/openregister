<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260326100001;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The drop of the three per-integration link tables replaced by generic linked-entity columns.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260326100001::class)]
class Version1Date20260326100001Test extends TestCase {

	private const TABLES = ['openregister_email_links', 'openregister_contact_links', 'openregister_deck_links'];

	/**
	 * @return array<string, array{0: array<int, string>}>
	 */
	public static function presentProvider(): array {
		return [
			'all three'   => [self::TABLES],
			'one'         => [['openregister_contact_links']],
			'first, last' => [['openregister_email_links', 'openregister_deck_links']],
			'none'        => [[]],
		];
	}

	/**
	 * Every link table that exists is dropped, in order, with one message each; the rest are left.
	 *
	 * @param array<int, string> $present The tables the schema holds.
	 *
	 * @return void
	 */
	#[DataProvider('presentProvider')]
	public function testExistingLinkTablesAreDropped(array $present): void {
		$dropped = [];
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$schema->method('dropTable')->willReturnCallback(static function (string $name) use (&$dropped, $schema) {
			$dropped[] = $name;
			return $schema;
		});

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260326100001())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame($present, $dropped);
		$this->assertSame(
			array_map(static fn (string $table): string => "Dropped $table (replaced by generic linked entity columns)", $present),
			$messages
		);
	}

	public function testOnlyTheThreeLinkTablesAreAskedFor(): void {
		$asked  = [];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static function (string $name) use (&$asked): bool {
			$asked[] = $name;
			return false;
		});

		(new Version1Date20260326100001())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(self::TABLES, $asked);
	}
}
