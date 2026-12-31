<?php

/**
 * RegisterMapper: a register read back from the lookup cache is used only when it is one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and reflection helpers use positional args.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterIdentifierLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A stale or corrupt cache entry must fall through to the database (null), never
 * reach the caller as something that is not a Register.
 */
#[CoversClass(\OCA\OpenRegister\Db\RegisterIdentifierLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
class RegisterMapperCachedRegisterTest extends TestCase {

	private function readBack(string $stored): ?Register {
		return (new ReflectionMethod(RegisterIdentifierLookup::class, 'unserializedRegister'))->invoke(null, $stored);
	}

	public function testAStoredRegisterComesBack(): void {
		$register = new Register();
		$register->setSlug('zaken');

		$back = $this->readBack(serialize($register));

		$this->assertInstanceOf(Register::class, $back);
		$this->assertSame('zaken', $back->getSlug());
	}

	public function testAStoredValueThatIsNoRegisterIsRefused(): void {
		$this->assertNull($this->readBack(serialize('zaken')));
		$this->assertNull($this->readBack(serialize(new \DateTime('2026-12-12'))));
	}

	public function testAClassOutsideTheAllowedOnesIsRefused(): void {
		$this->assertNull($this->readBack(serialize(new \ArrayObject([1]))));
	}

	public function testAPayloadThatThrowsWhileUnserialisingIsRefused(): void {
		// DateTime is an allowed class, and refuses state it cannot read by throwing.
		$this->assertNull($this->readBack('O:8:"DateTime":1:{s:4:"date";i:5;}'));
	}
}
