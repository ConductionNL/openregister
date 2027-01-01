<?php

/**
 * Unit test for ListedSeed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ListedSeed;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ListedSeed::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ListedSeedTest extends TestCase {

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	public function testTheSeedKeepsItsRegisterSchemaAndContext(): void {
		$register = $this->register(3);
		$schema   = $this->schema(8);
		$user     = $this->createMock(IUser::class);

		$seed = new ListedSeed($register, $schema, ['slug' => 'main-office', 'appId' => 'decidiq', 'user' => $user]);

		$this->assertSame($register, $seed->register);
		$this->assertSame($schema, $seed->schema);
		$this->assertSame('main-office', $seed->slug);
		$this->assertSame('decidiq', $seed->appId);
		$this->assertSame($user, $seed->actingUser);
	}

	public function testTheSeedKeyJoinsRegisterSchemaAndSlug(): void {
		$seed = new ListedSeed($this->register(3), $this->schema(8), ['slug' => 'main-office', 'appId' => 'decidiq', 'user' => null]);

		$this->assertSame('3/8/main-office', $seed->seedKey());
	}

	public function testTheSeedKeyChangesWithTheRegisterAndSchema(): void {
		$first  = new ListedSeed($this->register(3), $this->schema(8), ['slug' => 'a', 'appId' => 'x', 'user' => null]);
		$second = new ListedSeed($this->register(4), $this->schema(9), ['slug' => 'a', 'appId' => 'x', 'user' => null]);

		$this->assertSame('3/8/a', $first->seedKey());
		$this->assertSame('4/9/a', $second->seedKey());
	}

	public function testANumericSlugIsWrittenIntoTheKey(): void {
		$seed = new ListedSeed($this->register(1), $this->schema(2), ['slug' => 42, 'appId' => 'x', 'user' => null]);

		$this->assertSame(42, $seed->slug);
		$this->assertSame('1/2/42', $seed->seedKey());
	}

	public function testWithoutAnAppThereIsNoSeedKey(): void {
		$seed = new ListedSeed($this->register(3), $this->schema(8), ['slug' => 'main-office', 'appId' => null, 'user' => null]);

		$this->assertNull($seed->appId);
		$this->assertNull($seed->actingUser);
		$this->assertNull($seed->seedKey());
	}

	public function testAnEmptyAppIdGivesNoSeedKey(): void {
		$seed = new ListedSeed($this->register(3), $this->schema(8), ['slug' => 'main-office', 'appId' => '', 'user' => null]);

		$this->assertNull($seed->seedKey());
	}
}//end class
