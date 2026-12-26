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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck
 * @covers \OCA\OpenRegister\Notifications\Service\Notification\NotificationDeclarationException
 * @uses   \OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl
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
 * @uses \OCA\OpenRegister\Notifications\Service\Notification\NotificationTransportValidator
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
 */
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
