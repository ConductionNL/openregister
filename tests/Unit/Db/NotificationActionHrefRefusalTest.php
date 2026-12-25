<?php

/**
 * The schema save refuses a `url` action the dispatcher would drop.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException;
use OCA\OpenRegister\Tests\Unit\Support\ProcessDeclarationChecksDispatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck
 * @covers \OCA\OpenRegister\Db\SchemaMapper
 * @covers \OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException
 * @covers \OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\DeclaredTrigger
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\ForcedChannelPolicy
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidators
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationContentValidator
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientValidator
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerValidator
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\RecipientEntry
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationReminderValidator
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder
 * @uses \OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\HandoffDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener
 * @uses \OCA\OpenRegister\Listener\SchemaDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\PartyAnnotationRule
 * @uses \OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck
 * @uses \OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks
 * @uses \OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks
 * @uses \OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener
 * @uses \OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener
 * @uses \OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener
 * @uses \OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener
 * @uses \OCA\OpenRegister\Reference\TeamResourceDeclaration
 * @uses \OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener
 * @uses \OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener
 * @uses \OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration
 * @uses \OCA\OpenRegister\Service\Retention\ExpiryDeclaration
 * @uses \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\RelationDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator
 * @uses \OCA\OpenRegister\Service\Search\SearchResultDeclaration
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class NotificationActionHrefRefusalTest extends TestCase {

	private static function schemaWith(array $target): Schema {
		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'Opened',
					'actions' => [['label' => ['nl' => 'Open'], 'target' => $target]],
				],
			],
		]);

		return $schema;
	}//end schemaWith()

	public static function refused(): array {
		return [
			'script through a host form' => ['javascript://x/%0aalert(1)'],
			'script' => ['javascript:alert(1)'],
			'other scheme' => ['custom://example.test/call'],
			'file transfer' => ['ftp://example.test/call'],
			'phone' => ['tel:+31201234567'],
			'not a url' => ['call'],
			'broken host' => ['http://exa mple.test/call'],
			'empty' => [''],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testARefusedHrefFailsTheSave(string $href): void {
		$checks = new NotificationAnnotationCheck(logger: $this->createMock(LoggerInterface::class));

		try {
			$checks->check(schema: self::schemaWith(['kind' => 'url', 'href' => $href]));
			$this->fail('The save went through.');
		} catch (NotificationDeclarationException $refusal) {
			$this->assertSame('notification-action-bad-href', $refusal->getErrors()[0]['code']);
			$this->assertStringContainsString('"opened"', $refusal->getMessage());
		}
	}//end testARefusedHrefFailsTheSave()

	public function testAMissingHrefFailsTheSave(): void {
		$this->expectException(NotificationDeclarationException::class);
		$checks = new NotificationAnnotationCheck(logger: $this->createMock(LoggerInterface::class));
		$checks->check(schema: self::schemaWith(['kind' => 'url']));
	}//end testAMissingHrefFailsTheSave()

	public static function accepted(): array {
		return [
			'https' => [['kind' => 'url', 'href' => 'https://example.test/call']],
			'http' => [['kind' => 'url', 'href' => 'http://example.test/call']],
			'upper case scheme' => [['kind' => 'url', 'href' => 'HTTPS://example.test/call']],
			'mail' => [['kind' => 'url', 'href' => 'mailto:info@example.test']],
			'other kind' => [['kind' => 'object-detail']],
		];
	}//end accepted()

	#[DataProvider('accepted')]
	public function testALinkableTargetSaves(array $target): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new NotificationAnnotationCheck(logger: $logger))->check(schema: self::schemaWith($target));
	}//end testALinkableTargetSaves()

	public function testAnImportOnlyWarnsAboutARefusedHref(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('target.href "call" is not an absolute URL'));

		(new NotificationAnnotationCheck(logger: $logger))->warn(schema: self::schemaWith(['kind' => 'url', 'href' => 'call']));
	}//end testAnImportOnlyWarnsAboutARefusedHref()

	public function testTheMapperWarnsOnlyWhileAnImportAsksIt(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$mapper = (new \ReflectionClass(SchemaMapper::class))->newInstanceWithoutConstructor();
		$check = function (Schema $schema): void {
			$this->checkDataDeclarations(schema: $schema);
		};
		(function (LoggerInterface $logger): void {
			$this->logger          = $logger;
			$this->eventDispatcher = new ProcessDeclarationChecksDispatcher(logger: $logger);
		})->call($mapper, $logger);
		$schema = self::schemaWith(['kind' => 'url', 'href' => 'call']);

		$this->assertFalse($mapper->warnOnUnlinkableNotificationActions());
		$check->call($mapper, $schema);
		$this->assertTrue($mapper->warnOnUnlinkableNotificationActions());
		$mapper->refuseUnlinkableNotificationActions();

		$this->expectException(NotificationDeclarationException::class);
		$check->call($mapper, $schema);
	}//end testTheMapperWarnsOnlyWhileAnImportAsksIt()

	public function testAnotherFaultStaysAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new NotificationAnnotationCheck(logger: $logger))->check(schema: self::schemaWith(['kind' => 'nonsense']));
	}//end testAnotherFaultStaysAWarning()
}//end class
