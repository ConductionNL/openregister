<?php

/**
 * The schema save refuses a malformed watchers block and an outbound transport without a handler; an unknown role stays a warning.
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
use OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl::class)]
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
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTransportValidator::class)]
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
final class NotificationDeclarationRefusalTest extends TestCase {

	/**
	 * A schema with one rule, its recipients and transports as given.
	 *
	 * @param array<int, mixed>      $recipients The rule's recipients.
	 * @param array<int, mixed>|null $transports The rule's transports, or null for none.
	 *
	 * @return Schema
	 */
	private static function schemaWith(array $recipients, ?array $transports = null): Schema {
		$rule = [
			'trigger' => ['type' => 'updated'],
			'channels' => ['nc-notification'],
			'recipients' => $recipients,
			'subject' => 'Termijn',
		];
		if ($transports !== null) {
			$rule['transports'] = $transports;
		}

		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration(['x-openregister-notifications' => ['termijn' => $rule]]);

		return $schema;
	}//end schemaWith()

	/**
	 * The code a save of this schema is refused with, null when it is stored.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null
	 */
	private function refusalOf(Schema $schema): ?string {
		$checks = new NotificationAnnotationCheck(logger: $this->createMock(LoggerInterface::class));
		try {
			$checks->check(schema: $schema);
		} catch (NotificationDeclarationException $refusal) {
			return $refusal->getErrors()[0]['code'];
		}

		return null;
	}//end refusalOf()

	public function testAWatchersBlockThatIsNotTrueIsRefused(): void {
		$this->assertSame('notification-recipient-watchers-not-true', $this->refusalOf(schema: self::schemaWith(recipients: [['watchers' => 'yes']])));
	}//end testAWatchersBlockThatIsNotTrueIsRefused()

	public function testAWatchersBlockThatIsTrueIsStored(): void {
		$this->assertNull($this->refusalOf(schema: self::schemaWith(recipients: [['watchers' => true]])));
	}//end testAWatchersBlockThatIsTrueIsStored()

	public function testAnOutboundTransportWithoutAHandlerIsRefused(): void {
		$schema = self::schemaWith(recipients: [['kind' => 'users', 'users' => ['admin']]], transports: [['kind' => 'outbound']]);

		$this->assertSame('notification-transport-no-handler', $this->refusalOf(schema: $schema));
	}//end testAnOutboundTransportWithoutAHandlerIsRefused()

	public function testAnUnknownRoleStaysAWarning(): void {
		$this->assertNull($this->refusalOf(schema: self::schemaWith(recipients: [['kind' => 'role', 'role' => 'toezichthouder']])));
	}//end testAnUnknownRoleStaysAWarning()

	public function testAnImportOnlyWarnsAboutEither(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$schema = self::schemaWith(recipients: [['watchers' => 'yes']], transports: [['kind' => 'outbound']]);

		(new NotificationAnnotationCheck(logger: $logger))->warn(schema: $schema);
	}//end testAnImportOnlyWarnsAboutEither()
}//end class
