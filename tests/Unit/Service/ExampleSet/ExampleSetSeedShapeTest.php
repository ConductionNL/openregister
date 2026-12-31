<?php

/**
 * Unit tests for ExampleSetSeedShape: an example-set fragment's seed hook declaration.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * part() for no declaration, a valid one, and each refusal.
 */
class ExampleSetSeedShapeTest extends TestCase {

	/**
	 * No declaration gives no seed part.
	 *
	 * @return void
	 */
	public function testNoDeclarationGivesNothing(): void {
		$this->assertSame(expected: [], actual: (new ExampleSetSeedShape(file: 'set.json'))->part(declared: []));
	}//end testNoDeclarationGivesNothing()

	/**
	 * A valid declaration is kept, with options defaulting to an empty list.
	 *
	 * @return void
	 */
	public function testValidDeclaration(): void {
		$shape = new ExampleSetSeedShape(file: 'set.json');

		$this->assertSame(
			expected: ['seed' => ['hook' => 'OCA\\Demo\\Seed\\Hook', 'seed' => 'base', 'options' => []]],
			actual: $shape->part(declared: ['hook' => 'OCA\\Demo\\Seed\\Hook', 'seed' => 'base'])
		);
		$this->assertSame(
			expected: ['seed' => ['hook' => 'OCA\\Demo_2', 'seed' => 'big', 'options' => ['rows' => 10]]],
			actual: $shape->part(declared: ['hook' => 'OCA\\Demo_2', 'seed' => 'big', 'options' => ['rows' => 10]])
		);
	}//end testValidDeclaration()

	/**
	 * Declarations that are refused.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refused(): array {
		return [
			'no hook'                 => [['seed' => 'base']],
			'hook outside OCA'        => [['hook' => 'App\\Seed', 'seed' => 'base']],
			'bare OCA'                => [['hook' => 'OCA', 'seed' => 'base']],
			'segment starts with digit' => [['hook' => 'OCA\\1Demo', 'seed' => 'base']],
			'trailing backslash'      => [['hook' => 'OCA\\Demo\\', 'seed' => 'base']],
			'no seed id'              => [['hook' => 'OCA\\Demo\\Hook']],
			'empty seed id'           => [['hook' => 'OCA\\Demo\\Hook', 'seed' => '']],
		];
	}//end refused()

	/**
	 * A declaration without an OCA\ hook class or a seed id is refused, naming the file.
	 *
	 * @param array<string, mixed> $declared The declaration.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefusesBadDeclaration(array $declared): void {
		$this->expectException(exception: ExampleSetException::class);
		$this->expectExceptionMessage(message: 'set.json: seed needs a hook');

		(new ExampleSetSeedShape(file: 'set.json'))->part(declared: $declared);
	}//end testRefusesBadDeclaration()

}//end class
