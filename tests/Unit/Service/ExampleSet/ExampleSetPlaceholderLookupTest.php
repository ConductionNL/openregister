<?php

/**
 * ExampleSetPlaceholderLookup answers what one placeholder of an example set stands for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPlaceholderLookup;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleSetPlaceholderLookup::class)]
#[UsesClass(ExampleSetMoment::class)]
class ExampleSetPlaceholderLookupTest extends TestCase {

	/**
	 * A fill context with one entry of every kind.
	 *
	 * @return array<string, mixed>
	 */
	private static function context(): array {
		return [
			'cast'          => ['sanne' => ['bsn' => '999994001', 'address' => ['number' => 14]], 'leeg' => ['naam' => '']],
			'views'         => ['open' => ['uuid' => 'view-uuid']],
			'tasks'         => ['bel' => ['uuid' => 'task-uuid']],
			'flows'         => ['intake' => ['uuid' => 'flow-uuid'], 'self' => ['uuid' => 'own-flow-uuid']],
			'accessLinks'   => ['deel' => ['url' => 'https://x.test/s/1']],
			'accounts'      => ['background' => ['uid' => 'demo_background']],
			'objects'       => ['case-1' => ['identifier' => 'Z-1'], 'plan' => ['id' => 'p', ExampleSetValues::PLANNED => true]],
			'files'         => ['dossier' => [20525, 20526, 0]],
			'lookups'       => ['caseType' => 'type-uuid'],
			'organisations' => ['zuiddrecht' => 'org-uuid'],
			'instance'      => ['baseUrl' => 'https://cloud.example.test'],
			'registers'     => ['zaken' => 7],
			'schemas'       => ['zaken/zaak' => 12],
			'set'           => ['slug' => 'demo'],
			'apps'          => ['pipelinq' => 'installed'],
			'today'         => new DateTimeImmutable('2026-10-13 12:00', new DateTimeZone('Europe/Amsterdam')),
		];
	}//end context()

	/**
	 * Placeholders and what they stand for.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function resolved(): array {
		return [
			'cast path keeps its type' => ['cast:sanne.address.number', 14],
			'view'                     => ['view:open.uuid', 'view-uuid'],
			'task'                     => ['task:bel.uuid', 'task-uuid'],
			'flow'                     => ['flow:intake.uuid', 'flow-uuid'],
			'flow self reads its uuid' => ['flow:self', 'own-flow-uuid'],
			'access link'              => ['accessLink:deel.url', 'https://x.test/s/1'],
			'account'                  => ['account:background.uid', 'demo_background'],
			'lookup by name'           => ['lookup:caseType', 'type-uuid'],
			'organisation'             => ['organisation:zuiddrecht', 'org-uuid'],
			'instance'                 => ['instance:baseUrl', 'https://cloud.example.test'],
			'register'                 => ['register:zaken', 7],
			'schema'                   => ['schema:zaken/zaak', 12],
			'object field'             => ['object:case-1.identifier', 'Z-1'],
			'planned object stand-in'  => ['object:plan.caseNumber', 'example-set-stand-in:plan.caseNumber'],
			'second file'              => ['file:dossier.1', 20526],
			'date'                     => ['date:-2', '2026-10-11'],
			'datetime in UTC'          => ['datetime:-1 09:12', '2026-10-12T07:12:00+00:00'],
			'month'                    => ['month:m-1', '2026-09'],
			'spaces after the colon'   => ['lookup: caseType', 'type-uuid'],
		];
	}//end resolved()

	/**
	 * Placeholders that cannot be filled.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unresolved(): array {
		return [
			'unknown kind'               => ['bogus:x.y'],
			'path without a field'       => ['cast:sanne'],
			'missing path'               => ['cast:sanne.phone'],
			'empty value is nothing'     => ['cast:leeg.naam'],
			'unknown name'               => ['lookup:other'],
			'object without planned row' => ['object:case-1.missing'],
			'planned object, no field'   => ['object:plan'],
			'file index not a number'    => ['file:dossier.first'],
			'file past the list'         => ['file:dossier.5'],
			'file id zero'               => ['file:dossier.2'],
			'runtime outside a flow'     => ['runtime:assignee'],
		];
	}//end unresolved()

	#[DataProvider('resolved')]
	public function testAPlaceholderResolvesToWhatItNames(string $placeholder, mixed $expected): void {
		$this->assertSame($expected, (new ExampleSetPlaceholderLookup())->valueOf(placeholder: $placeholder, context: self::context()));
	}

	#[DataProvider('unresolved')]
	public function testAPlaceholderThatCannotBeFilledIsNull(string $placeholder): void {
		$this->assertNull((new ExampleSetPlaceholderLookup())->valueOf(placeholder: $placeholder, context: self::context()));
	}

	public function testARuntimeTemplateOnlyInAFlowAndNeverEmpty(): void {
		$lookup  = new ExampleSetPlaceholderLookup();
		$context = [ExampleSetValues::RUNTIME => true];

		$this->assertSame('{{ assignee }}', $lookup->valueOf(placeholder: 'runtime:assignee', context: $context));
		$this->assertNull($lookup->valueOf(placeholder: 'runtime:', context: $context));
	}

	public function testDaysNeedAnInstallDay(): void {
		$this->assertNull((new ExampleSetPlaceholderLookup())->valueOf(placeholder: 'date:+1', context: []));
	}
}//end class
