<?php

/**
 * Unit tests for ReadRuleBlock and ReadRuleSchemaBlocks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Audit\ReadRuleBlock;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Audit\ReadRuleRequests;
use OCA\OpenRegister\Service\Audit\ReadRuleSchemaBlocks;
use OCA\OpenRegister\Service\Audit\RuleDigest;
use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Rbac\McpScope;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleBlock::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleSchemaBlocks::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleRequests::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadRuleCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\RuleDigest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ReadRuleBlockTest extends TestCase {

	private function object(string $owner = 'eigenaar', ?string $schema = '7'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner($owner);
		$object->setSchema($schema);
		$object->setObject(['titel' => 'Zaak']);
		return $object;
	}

	public function testRuleEntriesKeepRulesAndDropScopesAndOtherValues(): void {
		$block = new ReadRuleBlock(['read' => [McpScope::SCOPE, 42, 'redactie', ['group' => 'b']]], '1.0');

		$this->assertSame([2 => 'redactie', 3 => ['group' => 'b']], $block->ruleEntries());
	}

	public function testAPublicBlockOrOneWithoutAReadListHasNoRuleEntries(): void {
		$this->assertSame([], (new ReadRuleBlock(null, null))->ruleEntries());
		$this->assertSame([], (new ReadRuleBlock(['read' => 'redactie'], null))->ruleEntries());
		$this->assertSame([], (new ReadRuleBlock(['public' => true, 'read' => ['redactie']], null))->ruleEntries());
	}

	public function testFirstAdmittingNamesTheFirstGrantedEntryWithTheVersion(): void {
		$authorization = ['read' => ['burgerzaken', 'redactie', 'public']];
		$block         = new ReadRuleBlock($authorization, '2.1');
		$requests      = (new ReadRuleRequests(new ReadRuleCaller('anna', ['redactie'], false), $this->object()))
			->forBlock($authorization, $this->createMock(ConditionMatcherInterface::class));

		$match = $block->firstAdmitting($requests);

		$this->assertNotNull($match);
		$this->assertSame('redactie', $match->rule);
		$this->assertSame('2.1', $match->version);
		$this->assertSame(RuleDigest::ofEntry('redactie'), $match->digest);
	}

	public function testFirstAdmittingIsNullWhenNoEntryAdmitsTheCaller(): void {
		$authorization = ['read' => ['burgerzaken']];
		$requests      = (new ReadRuleRequests(new ReadRuleCaller('anna', ['redactie'], false), $this->object()))
			->forBlock($authorization, $this->createMock(ConditionMatcherInterface::class));

		$this->assertNull((new ReadRuleBlock($authorization, '1.0'))->firstAdmitting($requests));
	}

	public function testOnlyAnAdministratorOrTheOwnerBypassesTheRules(): void {
		$this->assertTrue((new ReadRuleRequests(new ReadRuleCaller('anna', ['admin']), $this->object()))->bypassesRules());
		$this->assertTrue((new ReadRuleRequests(new ReadRuleCaller('anna', [], false), $this->object('anna')))->bypassesRules());
		$this->assertFalse((new ReadRuleRequests(new ReadRuleCaller('anna', ['redactie'], false), $this->object()))->bypassesRules());
		$this->assertFalse((new ReadRuleRequests(new ReadRuleCaller(null), $this->object('')))->bypassesRules());
	}

	public function testTheSchemaBlockCarriesItsAuthorizationAndVersion(): void {
		$schema = new Schema();
		$schema->setAuthorization(['read' => ['redactie']]);
		$schema->setVersion('3.0.0');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')
			->willReturn($schema);

		$block = (new ReadRuleSchemaBlocks($schemas, $this->createMock(LoggerInterface::class)))->of($this->object());

		$this->assertNotNull($block);
		$this->assertSame(['read' => ['redactie']], $block->authorization);
		$this->assertSame('3.0.0', $block->version);
	}

	public function testNoBlockWithoutASchemaOrWhenItCannotBeLoaded(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$blocks = new ReadRuleSchemaBlocks($schemas, $logger);

		$this->assertNull($blocks->of($this->object(schema: null)));
		$this->assertNull($blocks->of($this->object()));
	}
}//end class
