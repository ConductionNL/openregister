<?php

/**
 * GeneratedIdentifierNumbers: the number one declared property draws from its counter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Listener\GeneratedIdentifierCounter;
use OCA\OpenRegister\Listener\GeneratedIdentifierIssueRun;
use OCA\OpenRegister\Listener\GeneratedIdentifierNumbers;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Drawing, skipping, keying, partitioning and advancing one property's counter.
 */
#[CoversClass(GeneratedIdentifierNumbers::class)]
#[UsesClass(GeneratedIdentifierCounter::class)]
#[UsesClass(GeneratedIdentifierIssueRun::class)]
#[UsesClass(GeneratedIdentifierDeclaration::class)]
final class GeneratedIdentifierNumbersTest extends TestCase {

	/**
	 * A run whose only declared property is `caseNumber`.
	 *
	 * @param array<string, mixed> $annotation The x-openregister-generated annotation.
	 * @param array<string, mixed> $data       The object data.
	 *
	 * @return GeneratedIdentifierIssueRun
	 */
	private static function issueRun(array $annotation, array $data=[]): GeneratedIdentifierIssueRun {
		$declaration = GeneratedIdentifierDeclaration::fromProperty(
			property: ['type' => 'string', GeneratedIdentifierDeclaration::ANNOTATION => $annotation],
			path: 'caseNumber'
		);
		self::assertNotNull($declaration);

		$run = new GeneratedIdentifierIssueRun();
		$run->declarations = ['caseNumber' => $declaration];
		$run->data = $data;
		$run->now = new DateTimeImmutable('2026-12-28T10:00:00Z');

		return $run;
	}//end issueRun()

	/**
	 * An empty property gets the next number of its own counter.
	 *
	 * @return void
	 */
	public function testAnEmptyPropertyDrawsTheNextNumber(): void {
		$sequences = $this->createMock(RunningNumbersInterface::class);
		$sequences->expects($this->once())->method('reserveNext')->with('gen:case|')->willReturn(42);
		$sequences->expects($this->never())->method('advanceTo');

		$number = (new GeneratedIdentifierNumbers($sequences))->numberFor(
			self::issueRun(['sequence' => 'case', 'format' => 'Z-{seq:4}'], ['title' => 'Permit']),
			'caseNumber'
		);

		$this->assertSame('Z-0042', $number);
	}//end testAnEmptyPropertyDrawsTheNextNumber()

	/**
	 * A supplied value is kept (null) and pushes the counter past it; one that does not parse is left alone.
	 *
	 * @return void
	 */
	public function testASuppliedValueIsKeptAndAdvancesTheCounter(): void {
		$sequences = $this->createMock(RunningNumbersInterface::class);
		$sequences->expects($this->never())->method('reserveNext');
		$sequences->expects($this->once())->method('advanceTo')->with('gen:case|', 17);
		$numbers = new GeneratedIdentifierNumbers($sequences);
		$annotation = ['sequence' => 'case', 'format' => 'Z-{seq:4}'];

		$this->assertNull($numbers->numberFor(self::issueRun($annotation, ['caseNumber' => 'Z-0017']), 'caseNumber'));
		$this->assertNull($numbers->numberFor(self::issueRun($annotation, ['caseNumber' => 'by hand 12']), 'caseNumber'));
	}//end testASuppliedValueIsKeptAndAdvancesTheCounter()

	/**
	 * Reserved values are skipped; a counter that only meets reserved values gives up.
	 *
	 * @return void
	 */
	public function testReservedValuesAreSkipped(): void {
		$sequences = $this->createMock(RunningNumbersInterface::class);
		$sequences->method('reserveNext')->willReturnOnConsecutiveCalls(2, 3, 4);
		$annotation = ['sequence' => 'case', 'format' => 'Z-{seq:4}', 'reserved' => ['Z-0002', '/0003$/']];

		$this->assertSame('Z-0004', (new GeneratedIdentifierNumbers($sequences))->numberFor(self::issueRun($annotation), 'caseNumber'));

		$always = $this->createMock(RunningNumbersInterface::class);
		$always->method('reserveNext')->willReturn(1);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('every value of sequence "case" tried was reserved');
		(new GeneratedIdentifierNumbers($always))->numberFor(
			self::issueRun(['sequence' => 'case', 'format' => 'Z-{seq}', 'reserved' => ['/^Z-/']]),
			'caseNumber'
		);
	}//end testReservedValuesAreSkipped()

	/**
	 * A partitioned counter keys on the partition value; a missing or non-scalar value shares the plain counter.
	 *
	 * @return void
	 */
	public function testAPartitionedCounterKeysOnItsPartition(): void {
		$asked = [];
		$sequences = $this->createMock(RunningNumbersInterface::class);
		$sequences->method('reserveNext')->willReturnCallback(
			static function (string $scope) use (&$asked): int {
				$asked[] = $scope;
				return 1;
			}
		);
		$numbers = new GeneratedIdentifierNumbers($sequences);
		$annotation = ['sequence' => 'case', 'format' => 'Z-{seq}', 'partitionBy' => 'team'];

		$numbers->numberFor(self::issueRun($annotation, ['team' => ' north ']), 'caseNumber');
		$numbers->numberFor(self::issueRun($annotation, ['team' => 7]), 'caseNumber');
		$numbers->numberFor(self::issueRun($annotation, ['team' => ['north']]), 'caseNumber');

		$this->assertSame(['gen:case@north|', 'gen:case@7|', 'gen:case|'], $asked);
	}//end testAPartitionedCounterKeysOnItsPartition()

	/**
	 * A random sequence is keyed with the instance secret, and refused without one.
	 *
	 * @return void
	 */
	public function testARandomSequenceNeedsTheInstanceSecret(): void {
		$sequences = $this->createMock(RunningNumbersInterface::class);
		$sequences->method('reserveNext')->willReturn(5);
		$annotation = ['sequence' => 'case', 'format' => 'Z-{seq}', 'kind' => 'random', 'length' => 8, 'alphabet' => '0123456789'];
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('secret', '')->willReturn('s3cret');

		$number = (new GeneratedIdentifierNumbers($sequences, $config))->numberFor(self::issueRun($annotation), 'caseNumber');

		$this->assertMatchesRegularExpression('/^Z-\d{8}$/', (string)$number);
		$this->assertSame($number, (new GeneratedIdentifierNumbers($sequences, $config))->numberFor(self::issueRun($annotation), 'caseNumber'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the instance has no secret to key a random sequence');
		(new GeneratedIdentifierNumbers($sequences))->numberFor(self::issueRun($annotation), 'caseNumber');
	}//end testARandomSequenceNeedsTheInstanceSecret()
}//end class
