<?php

/**
 * Direct tests for HarvestSourceRules::protectedFieldsOf.
 *
 * The property names a harvest never writes, as the source declares them:
 * only non-empty strings count, in the order given, and a source that
 * declares none protects nothing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-protected-fields-and-provenance-are-never-taken-from-the-source-req-haf-008
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestSourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class)]
#[CoversMethod(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class, 'protectedFieldsOf')]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
final class HarvestProtectedFieldsOfTest extends TestCase {

	/**
	 * A source declaring the given protected fields.
	 *
	 * @param array<int, mixed>|null $fields The declared fields.
	 *
	 * @return Source
	 */
	private function source(?array $fields): Source {
		$source = new Source();
		$source->setProtectedFields($fields);
		return $source;
	}//end source()

	/**
	 * The declared names come back as given, in order.
	 *
	 * @return void
	 */
	public function testTheDeclaredNamesComeBackInOrder(): void {
		$this->assertSame(['status', 'behandelaar', 'notities'], HarvestSourceRules::protectedFieldsOf($this->source(['status', 'behandelaar', 'notities'])));
	}//end testTheDeclaredNamesComeBackInOrder()

	/**
	 * A source that declares nothing protects nothing.
	 *
	 * @return void
	 */
	public function testASourceWithoutProtectedFieldsProtectsNothing(): void {
		$this->assertSame([], HarvestSourceRules::protectedFieldsOf($this->source(null)));
		$this->assertSame([], HarvestSourceRules::protectedFieldsOf($this->source([])));
	}//end testASourceWithoutProtectedFieldsProtectsNothing()

	/**
	 * Empty names and values that are not strings are dropped; the list is reindexed.
	 *
	 * @return void
	 */
	public function testOnlyNonEmptyStringsCount(): void {
		$fields = HarvestSourceRules::protectedFieldsOf($this->source(['', 'status', 7, null, ['nested'], 'notities', true]));

		$this->assertSame(['status', 'notities'], $fields);
		$this->assertTrue(array_is_list($fields));
	}//end testOnlyNonEmptyStringsCount()
}//end class
