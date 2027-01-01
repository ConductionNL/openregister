<?php

/**
 * Unit tests for the register and schema slugs DedupRuleResolver stores a dismissal under.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/duplicate-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A numeric reference and a slug land on the same dismissal rows; an unresolvable one is kept as given.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class DedupRuleResolverScopeSlugsTest extends TestCase {

	private function resolver(?Register $register, ?Schema $schema, bool $fails = false): DedupRuleResolver {
		$scoped = $this->createMock(SchemaLookupInterface::class);
		$call = $scoped->expects($this->once())->method('resolvePair')->with(5, 'person');
		if ($fails === true) {
			$call->willThrowException(new RuntimeException('no such register'));
		} else {
			$call->willReturn(['register' => $register, 'schema' => $schema]);
		}

		return new DedupRuleResolver($scoped);
	}//end resolver()

	private static function register(?string $slug): Register {
		$register = new Register();
		$register->setSlug($slug);
		return $register;
	}//end register()

	private static function schema(?string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	public function testResolvedReferencesAreStoredUnderTheirSlugs(): void {
		$slugs = $this->resolver(self::register('crm'), self::schema('persoon'))->scopeSlugs(5, 'person');
		$this->assertSame(['crm', 'persoon'], $slugs);
	}//end testResolvedReferencesAreStoredUnderTheirSlugs()

	public function testAnUnresolvablePairIsKeptAsGiven(): void {
		$this->assertSame(['5', 'person'], $this->resolver(null, null, true)->scopeSlugs(5, 'person'));
	}//end testAnUnresolvablePairIsKeptAsGiven()

	public function testASlugLessRegisterOrSchemaFallsBackToTheReference(): void {
		$this->assertSame(['5', 'persoon'], $this->resolver(self::register(null), self::schema('persoon'))->scopeSlugs(5, 'person'));
		$this->assertSame(['crm', 'person'], $this->resolver(self::register('crm'), self::schema(''))->scopeSlugs(5, 'person'));
	}//end testASlugLessRegisterOrSchemaFallsBackToTheReference()
}//end class
