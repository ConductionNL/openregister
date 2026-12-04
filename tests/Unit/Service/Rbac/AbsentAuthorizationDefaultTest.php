<?php

/**
 * The absent-authorization default and its once-per-schema refusal line.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\AbsentAuthorizationDefault;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * @covers \OCA\OpenRegister\Service\Rbac\AbsentAuthorizationDefault
 */
class AbsentAuthorizationDefaultTest extends TestCase {

	/**
	 * A logger that keeps what it was told.
	 *
	 * @var AbstractLogger&object{lines: list<array{string, string, array}>}
	 */
	private AbstractLogger $logger;

	/**
	 * A new request, a logger that remembers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		$this->logger = new class extends AbstractLogger {
			/**
			 * The lines logged.
			 *
			 * @var list<array{string, string, array}>
			 */
			public array $lines = [];

			/**
			 * Remember a line.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->lines[] = [(string)$level, (string)$message, $context];
			}
		};
	}//end setUp()

	/**
	 * A schema.
	 *
	 * @param int    $id   Its id.
	 * @param string $slug Its slug.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * Only a block that says nothing leaves the answer to the default; every declared shape decides itself.
	 *
	 * @return void
	 */
	public function testOnlyAnAbsentBlockIsDecidedByTheDefault(): void {
		$default = new AbsentAuthorizationDefault();

		$this->assertTrue($default->decides(authorization: null));
		$this->assertTrue($default->decides(authorization: []));
		$this->assertFalse($default->decides(authorization: ['public' => true]), 'the public opt-in is something said');
		$this->assertFalse($default->decides(authorization: ['read' => ['public']]));
		$this->assertFalse($default->decides(authorization: ['read' => ['authenticated']]));
		$this->assertFalse($default->decides(authorization: ['read' => ['behandelaars']]));
	}//end testOnlyAnAbsentBlockIsDecidedByTheDefault()

	/**
	 * The default refuses an anonymous caller and admits a signed-in one: the pair, not one half.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public function testTheDefaultRefusesAnonymousAndAdmitsSignedIn(): void {
		$default = new AbsentAuthorizationDefault();

		$this->assertTrue($default->refuses(authorization: null, userId: null));
		$this->assertTrue($default->refuses(authorization: [], userId: ''));
		$this->assertFalse($default->refuses(authorization: null, userId: 'alice'));
		$this->assertFalse($default->refuses(authorization: ['read' => ['behandelaars']], userId: null), 'a declared refusal is not the default\'s');
	}//end testTheDefaultRefusesAnonymousAndAdmitsSignedIn()

	/**
	 * One line per schema per request, whatever the number of rows, verbs or planes that refuse it.
	 *
	 * @return void
	 */
	public function testTheRefusalIsLoggedOncePerSchemaPerRequest(): void {
		$default = new AbsentAuthorizationDefault();
		$zaak    = self::schema(id: 41, slug: 'zaak');

		for ($row = 0; $row < 100; $row++) {
			$default->record(logger: $this->logger, schema: $zaak, action: 'read');
		}

		$default->record(logger: $this->logger, schema: $zaak, action: 'update');
		$this->assertCount(1, $this->logger->lines, 'a list endpoint must not flood the log');

		$default->record(logger: $this->logger, schema: self::schema(id: 42, slug: 'besluit'), action: 'read');
		$this->assertCount(2, $this->logger->lines, 'another schema is another line');

		(new AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		$default->record(logger: $this->logger, schema: $zaak, action: 'read');
		$this->assertCount(3, $this->logger->lines, 'the next request logs again');
	}//end testTheRefusalIsLoggedOncePerSchemaPerRequest()

	/**
	 * The line names the schema, says the default decided, and names the remedy.
	 *
	 * @return void
	 */
	public function testTheLineNamesTheSchemaTheCauseAndTheRemedy(): void {
		(new AbsentAuthorizationDefault())->record(logger: $this->logger, schema: self::schema(id: 41, slug: 'zaak'), action: 'read');

		[$level, $message, $context] = $this->logger->lines[0];
		$this->assertSame('info', $level);
		$this->assertStringContainsString('"zaak"', $message);
		$this->assertStringContainsString('declares no authorization', $message);
		$this->assertStringContainsString('group `public`', $message, 'the remedy to open it');
		$this->assertStringContainsString('declare its authorization', $message, 'the remedy to keep it closed');
		$this->assertSame('absent-default', $context['cause']);
		$this->assertSame('zaak', $context['schema']);
		$this->assertSame('41', $context['schemaId']);
	}//end testTheLineNamesTheSchemaTheCauseAndTheRemedy()
}//end class
