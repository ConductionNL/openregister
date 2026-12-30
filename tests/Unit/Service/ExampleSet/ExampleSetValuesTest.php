<?php

/**
 * Tests for ExampleSetValues: every placeholder form, typed whole values and gaps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
class ExampleSetValuesTest extends TestCase {
	private ExampleSetValues $values;

	/** @var array<string, mixed> */
	private array $context;

	protected function setUp(): void {
		parent::setUp();
		$this->values  = new ExampleSetValues();
		$this->context = [
			'cast'    => [
				'sanne' => ['bsn' => '999994001', 'address' => ['number' => 14, 'street' => 'Lindelaan']],
				'firm'  => [
					'officers' => [['name' => 'Sanne', 'since' => '{{date:-21}}', 'houseNumber' => 14]],
					'loop'     => ['{{cast:sanne.bsn}}'],
				],
			],
			'objects' => ['case-1' => ['id' => 'abc', 'identifier' => 'Z-1']],
			'files'   => ['dossier-1' => [20525, 20526]],
			'lookups' => ['caseType' => 'type-uuid'],
			'today'   => new DateTimeImmutable('2026-10-13 12:00', new DateTimeZone('Europe/Amsterdam')),
			'accounts'      => ['background' => ['uid' => 'demo_background']],
			'organisations' => ['zuiddrecht' => 'org-uuid'],
			'instance'      => ['baseUrl' => 'https://cloud.example.test'],
		];
	}

	/**
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function filled(): array {
		return [
			'cast field'                => ['{{cast:sanne.bsn}}', '999994001'],
			'nested cast field'         => ['{{cast:sanne.address.street}}', 'Lindelaan'],
			'a whole number keeps type' => ['{{cast:sanne.address.number}}', 14],
			'interpolated number'       => ['Lindelaan {{cast:sanne.address.number}}', 'Lindelaan 14'],
			'date in the past'          => ['{{date:-2}}', '2026-10-11'],
			'date in the future'        => ['{{date:+13}}', '2026-10-26'],
			'datetime'                  => ['{{datetime:-1 09:12}}', '2026-10-12T07:12:00+00:00'],
			'object field'              => ['Zaak {{object:case-1.identifier}}', 'Zaak Z-1'],
			'lookup'                    => ['{{lookup:caseType}}', 'type-uuid'],
			'nested arrays'             => [['a' => ['{{cast:sanne.bsn}}']], ['a' => ['999994001']]],
			'plain values pass'         => [true, true],
			'next thursday'             => ['{{date:+7@thu}}', '2026-10-22'],
			'today is a tuesday'        => ['{{date:0@tue}}', '2026-10-13'],
			'a weekday with a time'     => ['{{datetime:+7@tue 19:30}}', '2026-10-20T17:30:00+00:00'],
			'service account'           => ['{{account:background.uid}}', 'demo_background'],
			'organisation'              => ['{{organisation:zuiddrecht}}', 'org-uuid'],
			'instance'                  => ['{{instance:baseUrl}}/x', 'https://cloud.example.test/x'],
			'a file id keeps its type'  => ['{{file:dossier-1.1}}', 20526],
			'a cast list fills its days' => [
				'{{cast:firm.officers}}',
				[['name' => 'Sanne', 'since' => '2026-09-22', 'houseNumber' => 14]],
			],
		];
	}

	#[DataProvider('filled')]
	public function testFillsEveryForm(mixed $declared, mixed $expected): void {
		$gaps = [];
		$this->assertSame($expected, $this->values->fill(value: $declared, scope: new ExampleSetFillScope(context: $this->context, gaps: $gaps)));
		$this->assertSame([], $gaps);
	}

	/**
	 * A moment keeps its local time through a datetime column, which stores the wall time without the offset and
	 * is read back as UTC, in summer and in winter time.
	 *
	 * @param string $today The install day, in Amsterdam.
	 *
	 * @return void
	 *
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-moment-placeholder-keeps-its-local-time-once-stored
	 */
	#[DataProvider('moments')]
	public function testAMomentKeepsItsLocalTimeThroughADatetimeColumn(string $today): void {
		$gaps      = [];
		$amsterdam = new DateTimeZone('Europe/Amsterdam');
		$context   = ['today' => new DateTimeImmutable($today, $amsterdam)];
		$filled    = $this->values->fill(value: '{{datetime:-1 09:05}}', scope: new ExampleSetFillScope(context: $context, gaps: $gaps));

		$column = (new DateTime($filled))->format('Y-m-d H:i:s');
		$read   = new DateTime($column, new DateTimeZone('UTC'));

		$this->assertSame([], $gaps);
		$this->assertSame('09:05', $read->setTimezone($amsterdam)->format('H:i'));
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function moments(): array {
		return [
			'summer time' => ['2026-10-13 12:00'],
			'winter time' => ['2026-11-04 12:00'],
		];
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function unresolved(): array {
		return [
			'unknown cast key'    => ['{{cast:nobody.uid}}'],
			'unknown cast field'  => ['{{cast:sanne.uid}}'],
			'cast key alone'      => ['{{cast:sanne}}'],
			'object of elsewhere' => ['{{object:other.id}}'],
			'unknown lookup'      => ['{{lookup:status}}'],
			'malformed date'      => ['{{date:yesterday}}'],
			'malformed datetime'  => ['{{datetime:-1 25:00}}'],
			'unknown kind'        => ['{{subject}}'],
			'unknown weekday'     => ['{{date:+7@thursday}}'],
			'unknown organisation' => ['{{organisation:nergens}}'],
			'unknown account'     => ['{{account:nobody.uid}}'],
			'file past the last'  => ['{{file:dossier-1.2}}'],
			'file without index'  => ['{{file:dossier-1}}'],
			'file of elsewhere'   => ['{{file:other.0}}'],
		];
	}

	/**
	 * An unresolved placeholder is reported and never becomes an empty string.
	 */
	#[DataProvider('unresolved')]
	public function testAnUnresolvedPlaceholderIsAGapNotAnEmptyString(string $placeholder): void {
		$gaps   = [];
		$filled = $this->values->fill(value: ['x' => 'a '.$placeholder], scope: new ExampleSetFillScope(context: $this->context, gaps: $gaps));

		$this->assertSame([$placeholder], $gaps);
		$this->assertSame('a '.$placeholder, $filled['x']);
	}

	/**
	 * A cast value that quotes the cast again is a gap and stays as written, so a fill never loops.
	 *
	 * @return void
	 */
	public function testACastValueNeverQuotesTheCast(): void {
		$gaps   = [];
		$filled = $this->values->fill(value: '{{cast:firm.loop}}', scope: new ExampleSetFillScope(context: $this->context, gaps: $gaps));

		$this->assertSame(['{{cast:sanne.bsn}}'], $filled);
		$this->assertSame(['{{cast:sanne.bsn}}'], $gaps);
	}

	public function testAPlannedObjectStandsInForAFieldTheRegisterMakes(): void {
		$context = $this->context;
		$context['objects']['case-2'] = ['id' => 'stand-in', ExampleSetValues::PLANNED => true];
		$gaps    = [];

		$this->assertSame('example-set-stand-in:case-2.identifier', $this->values->fill(value: '{{object:case-2.identifier}}', scope: new ExampleSetFillScope(context: $context, gaps: $gaps)));
		$this->assertSame([], $gaps);
	}

	/**
	 * In a flow, `{{runtime:...}}` becomes the template the flow fills when it runs; anywhere else it is a gap.
	 *
	 * @return void
	 */
	public function testARuntimePlaceholderFillsOnlyInAFlow(): void {
		$gaps    = [];
		$context = ($this->context + [ExampleSetValues::RUNTIME => true]);
		$filled  = $this->values->fill(
			value: ['recipients' => ['{{runtime:assignee}}'], 'match' => ['uuid' => '{{runtime:id}}'], 'body' => 'Voor {{runtime:client.name}}'],
			scope: new ExampleSetFillScope(context: $context, gaps: $gaps)
		);

		$this->assertSame(['recipients' => ['{{ assignee }}'], 'match' => ['uuid' => '{{ id }}'], 'body' => 'Voor {{ client.name }}'], $filled);
		$this->assertSame([], $gaps);

		$outside = [];
		$this->values->fill(value: '{{runtime:assignee}}', scope: new ExampleSetFillScope(context: $this->context, gaps: $outside));
		$this->assertSame(['{{runtime:assignee}}'], $outside);

		$empty = [];
		$this->values->fill(value: '{{runtime:}}', scope: new ExampleSetFillScope(context: $context, gaps: $empty));
		$this->assertSame(['{{runtime:}}'], $empty);
	}
}
