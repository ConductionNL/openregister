<?php

/**
 * ShaclConfigurationRuleTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The value rules of the `shacl` block: allowed values, exact slice keys, caps.
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationRule::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema\ShaclValuePath::class)]
class ShaclConfigurationRuleTest extends TestCase
{

	/**
	 * The refusal a block gets.
	 *
	 * @param mixed $block The block.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function refusal(mixed $block): ShaclConfigurationException {
		try {
			(new ShaclConfigurationRule())->validate(value: $block);
		} catch (ShaclConfigurationException $refusal) {
			return $refusal;
		}

		$this->fail(message: 'The block was accepted.');
	}//end refusal()

	/**
	 * A complete block is kept as given.
	 *
	 * @return void
	 */
	public function testAFullBlockIsKeptAsGiven(): void {
		$block = [
			'mode'              => 'enforce',
			'neighbourDepth'    => 0,
			'sparqlConstraints' => 'report',
			'closedShape'       => false,
			'shapes'            => [ConfigurationEntryRulesTest::slice()],
		];

		$this->assertSame(expected: $block, actual: (new ShaclConfigurationRule())->validate(value: $block));
		$this->assertSame(expected: [], actual: (new ShaclConfigurationRule())->validate(value: []));
	}//end testAFullBlockIsKeptAsGiven()

	/**
	 * Wrong values and unknown keys are shacl_config_invalid naming the key.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function invalidBlocks(): array {
		$slice = ConfigurationEntryRulesTest::slice();
		return [
			'not an object'          => ['warn', 'shacl'],
			'unknown mode'           => [['mode' => 'strict'], 'mode'],
			'depth three'            => [['neighbourDepth' => 3], 'neighbourDepth'],
			'depth as text'          => [['neighbourDepth' => '1'], 'neighbourDepth'],
			'sparql word'            => [['sparqlConstraints' => 'ignore'], 'sparqlConstraints'],
			'closedShape as text'    => [['closedShape' => 'yes'], 'closedShape'],
			'shapes not a list'      => [['shapes' => ['a' => $slice]], 'shapes'],
			'slice with extra key'   => [['shapes' => [$slice + ['note' => 'x']]], 'shapes.0.note'],
			'slice without sha256'   => [['shapes' => [array_diff_key($slice, ['sha256' => true])]], 'shapes.0.sha256'],
			'format rdfxml'          => [['shapes' => [array_merge($slice, ['format' => 'rdfxml'])]], 'shapes.0.format'],
			'short sha256'           => [['shapes' => [array_merge($slice, ['sha256' => 'abc'])]], 'shapes.0.sha256'],
			'negative shapeCount'    => [['shapes' => [array_merge($slice, ['shapeCount' => -1])]], 'shapes.0.shapeCount'],
			'targetIris not a list'  => [['shapes' => [array_merge($slice, ['targetIris' => 'https://example.org/X'])]], 'shapes.0.targetIris'],
			'source with extra key'  => [['shapes' => [array_merge($slice, ['source' => ['kind' => 'url', 'token' => 's']])]], 'shapes.0.source.token'],
			'source of unknown kind' => [['shapes' => [array_merge($slice, ['source' => ['kind' => 'email']])]], 'shapes.0.source.kind'],
			'empty body'             => [['shapes' => [array_merge($slice, ['body' => ''])]], 'shapes.0.body'],
		];
	}//end invalidBlocks()

	/**
	 * Each invalid block is refused with shacl_config_invalid naming the key.
	 *
	 * @param mixed  $block The block.
	 * @param string $key   The key the refusal names.
	 *
	 * @return void
	 */
	#[DataProvider('invalidBlocks')]
	public function testAnInvalidBlockNamesTheKey(mixed $block, string $key): void {
		$refusal = $this->refusal(block: $block);

		$this->assertSame(expected: 'shacl_config_invalid', actual: $refusal->getErrorCode());
		$this->assertSame(expected: ['key' => $key], actual: $refusal->getDetail());
	}//end testAnInvalidBlockNamesTheKey()

	/**
	 * A slice over 256 KiB, slices over 1 MiB together and more than 20 slices are shapes_too_large.
	 *
	 * @return void
	 */
	public function testTheCapsAreShapesTooLarge(): void {
		$slice = ConfigurationEntryRulesTest::slice();

		$big = $this->refusal(block: ['shapes' => [array_merge($slice, ['body' => str_repeat('#', ShaclConfigurationRule::SLICE_BYTES + 1)])]]);
		$this->assertSame(expected: 'shapes_too_large', actual: $big->getErrorCode());
		$this->assertSame(expected: ['key' => 'shapes.0', 'bytes' => ShaclConfigurationRule::SLICE_BYTES + 1], actual: $big->getDetail());

		$quarter = array_merge($slice, ['body' => str_repeat('#', ShaclConfigurationRule::SLICE_BYTES)]);
		$full = (new ShaclConfigurationRule())->validate(value: ['shapes' => array_fill(0, 4, $quarter)]);
		$this->assertCount(expectedCount: 4, haystack: $full['shapes'], message: 'Exactly 1 MiB is allowed');
		$total = $this->refusal(block: ['shapes' => array_fill(0, 5, $quarter)]);
		$this->assertSame(expected: 'shapes_too_large', actual: $total->getErrorCode());
		$this->assertSame(expected: ['bytes' => 5 * ShaclConfigurationRule::SLICE_BYTES], actual: $total->getDetail());

		$many = $this->refusal(block: ['shapes' => array_fill(0, ShaclConfigurationRule::MAX_SLICES + 1, $slice)]);
		$this->assertSame(expected: 'shapes_too_large', actual: $many->getErrorCode());
		$this->assertSame(expected: ['slices' => 21], actual: $many->getDetail());
	}//end testTheCapsAreShapesTooLarge()

	/**
	 * An oversized slice is refused on its size before its body is parsed.
	 *
	 * @return void
	 */
	public function testAnOversizedSliceIsNotParsed(): void {
		$bodies = $this->createMock(originalClassName: \OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface::class);
		$bodies->expects($this->never())->method('refuseUnparseable');
		$slice = array_merge(ConfigurationEntryRulesTest::slice(), ['body' => str_repeat('#', ShaclConfigurationRule::SLICE_BYTES + 1)]);

		try {
			(new ShaclConfigurationRule(bodies: $bodies))->validate(value: ['shapes' => [$slice]]);
			$this->fail(message: 'An oversized slice was accepted.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shapes_too_large', actual: $refusal->getErrorCode());
		}
	}//end testAnOversizedSliceIsNotParsed()
}//end class
