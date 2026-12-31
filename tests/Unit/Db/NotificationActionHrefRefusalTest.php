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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ForcedChannelPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationContentValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RecipientEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationReminderValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\IdentityDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\HandoffDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
