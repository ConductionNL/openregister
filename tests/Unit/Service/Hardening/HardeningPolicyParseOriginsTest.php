<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The stored allowed-origins setting is a comma list: each entry trimmed and
 * lower-cased, blanks dropped, the first of each duplicate kept, order kept.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */
#[CoversClass(HardeningPolicy::class)]
final class HardeningPolicyParseOriginsTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function lists(): array {
		return [
			'empty' => ['', []],
			'only commas and spaces' => [' , ,, ', []],
			'one origin' => ['https://portal.example.nl', ['https://portal.example.nl']],
			'trimmed and lower-cased' => ['  HTTPS://Portal.Example.NL  ', ['https://portal.example.nl']],
			'order kept' => ['https://b.example,https://a.example', ['https://b.example', 'https://a.example']],
			'duplicates after lower-casing dropped' => [
				'https://a.example, HTTPS://A.EXAMPLE ,https://b.example,https://a.example',
				['https://a.example', 'https://b.example'],
			],
			'a newline inside an entry is trimmed' => ["https://a.example\n,https://b.example", ['https://a.example', 'https://b.example']],
		];
	}//end lists()

	/**
	 * @param string       $raw     The stored setting.
	 * @param list<string> $origins The parsed origins.
	 *
	 * @return void
	 */
	#[DataProvider('lists')]
	public function testTheListIsParsed(string $raw, array $origins): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with(HardeningPolicy::APP_ID, HardeningPolicy::ORIGINS_KEY, '')->willReturn($raw);

		$this->assertSame($origins, (new HardeningPolicy(appConfig: $config))->allowedOrigins());
	}//end testTheListIsParsed()
}//end class
