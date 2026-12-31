<?php

/**
 * McpStepConfig: the optional keys and the arguments object of an MCP tool step are checked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig::class)]
final class McpStepConfigTest extends TestCase {

	/**
	 * The config under test.
	 *
	 * @var McpStepConfig
	 */
	private McpStepConfig $config;

	/**
	 * Build the config with a pass-through translator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->config = new McpStepConfig($l10n);
	}//end setUp()

	/**
	 * A minimal config that runs.
	 *
	 * @param array<string, mixed> $extra Keys to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function step(array $extra=[]): array {
		return array_merge(['serverUrl' => 'https://mcp.example.org', 'toolName' => 'lookup'], $extra);
	}//end step()

	/**
	 * A config without optional keys, or with well-formed ones, passes.
	 *
	 * @return void
	 */
	public function testWellFormedOptionalKeysPass(): void {
		$this->config->validate(self::step());
		$this->config->validate(self::step(['credentialId' => 'cred-1', 'resultKey' => 'answer_1']));
		$this->config->validate(self::step(['resultKey' => '']));
		$this->addToAssertionCount(3);
	}//end testWellFormedOptionalKeysPass()

	/**
	 * A credential that is not a string id is refused.
	 *
	 * @return void
	 */
	public function testANonStringCredentialIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The credential of an MCP tool step is named by its id.');
		$this->config->validate(self::step(['credentialId' => 12]));
	}//end testANonStringCredentialIsRefused()

	/**
	 * A result key that is not a plain field name is refused.
	 *
	 * @return void
	 */
	public function testAResultKeyThatIsNoFieldNameIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The result field of an MCP tool step must be a plain field name.');
		$this->config->validate(self::step(['resultKey' => '1st.answer']));
	}//end testAResultKeyThatIsNoFieldNameIsRefused()

	/**
	 * A result key that is not a string is refused.
	 *
	 * @return void
	 */
	public function testANonStringResultKeyIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->config->validate(self::step(['resultKey' => ['answer']]));
	}//end testANonStringResultKeyIsRefused()

	/**
	 * Arguments given as an array, a JSON object, a blank string or not at all are read.
	 *
	 * @return void
	 */
	public function testArgumentsAreReadFromEveryAcceptedForm(): void {
		self::assertSame(['q' => 'x'], $this->config->arguments(['arguments' => ['q' => 'x']]));
		self::assertSame(['q' => 'x'], $this->config->arguments(['arguments' => '{"q":"x"}']));
		self::assertSame([], $this->config->arguments(['arguments' => '  ']));
		self::assertSame([], $this->config->arguments([]));
		self::assertSame([], $this->config->arguments(['arguments' => '[]']));
	}//end testArgumentsAreReadFromEveryAcceptedForm()

	/**
	 * Arguments that are invalid JSON, a list, JSON null or a scalar are refused.
	 *
	 * @param mixed $arguments The configured arguments.
	 *
	 * @return void
	 */
	#[DataProvider('refusedArguments')]
	public function testArgumentsThatAreNoObjectAreRefused(mixed $arguments): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The arguments of an MCP tool step must be a JSON object.');
		$this->config->arguments(['arguments' => $arguments]);
	}//end testArgumentsThatAreNoObjectAreRefused()

	/**
	 * Arguments that are no object.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function refusedArguments(): array {
		return [
			'invalid json' => ['{q:'],
			'json list'    => ['[1,2]'],
			'json null'    => ['null'],
			'array list'   => [['a', 'b']],
			'integer'      => [5],
		];
	}//end refusedArguments()
}//end class
