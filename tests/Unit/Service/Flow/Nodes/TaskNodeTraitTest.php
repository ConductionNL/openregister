<?php

/**
 * TaskNodeTraitTest: who a task node acts for, and the timeout fields it offers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\TaskNodeTrait;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * A host for the trait that exposes its two helpers.
 */
final class TaskNodeHost {
	use TaskNodeTrait;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(private readonly IL10N $l10n) {
	}//end __construct()

	/**
	 * The acting identity.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string|null
	 */
	public function acting(array $context): ?string {
		return $this->actingIdentity(context: $context);
	}//end acting()

	/**
	 * The timeout fields.
	 *
	 * @param string $help The help of the onTimeout field.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function timeoutFields(string $help): array {
		return $this->timeoutFieldsWith(onTimeoutHelp: $help);
	}//end timeoutFields()
}//end class

#[CoversTrait(\OCA\OpenRegister\Service\Flow\Nodes\TaskNodeTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Flow\Nodes\FormFieldsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeFormField::class)]
class TaskNodeTraitTest extends TestCase {

	/**
	 * A host with pass-through translations.
	 *
	 * @return TaskNodeHost
	 */
	private function host(): TaskNodeHost {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TaskNodeHost(l10n: $l10n);
	}//end host()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function contexts(): array {
		return [
			'runAs wins' => [['runAs' => 'jan', 'triggeredBy' => 'piet'], 'jan'],
			'runAs trimmed' => [['runAs' => '  jan '], 'jan'],
			'blank runAs falls to triggeredBy' => [['runAs' => '  ', 'triggeredBy' => 'piet'], 'piet'],
			'only triggeredBy' => [['triggeredBy' => 'piet'], 'piet'],
			'nobody' => [['runAs' => '', 'triggeredBy' => ''], null],
			'empty context' => [[], null],
		];
	}//end contexts()

	/**
	 * The run's runAs wins, then whoever triggered it; blanks count as absent.
	 *
	 * @param array<string, mixed> $context  The run context.
	 * @param string|null          $expected The acting uid.
	 *
	 * @return void
	 */
	#[DataProvider('contexts')]
	public function testActingIdentity(array $context, ?string $expected): void {
		$this->assertSame($expected, $this->host()->acting($context));
	}//end testActingIdentity()

	/**
	 * Three timeout fields, the first carrying the node's own help.
	 *
	 * @return void
	 */
	public function testTimeoutFields(): void {
		$fields = $this->host()->timeoutFields('Wat er gebeurt na de deadline');

		$this->assertSame(['onTimeout', 'onReject', 'heartbeatMinutes'], array_column($fields, 'key'));
		$this->assertSame(['text', 'text', 'number'], array_column($fields, 'type'));
		$this->assertSame('Wat er gebeurt na de deadline', $fields[0]['help']);
		$this->assertSame('On timeout', $fields[0]['label']);
		$this->assertStringContainsString('dead_letter', $fields[1]['help']);
	}//end testTimeoutFields()
}//end class
