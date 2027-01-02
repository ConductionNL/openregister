<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator;
use PHPUnit\Framework\TestCase;

class NotificationAnnotationValidatorTest extends TestCase {
	private NotificationAnnotationValidator $v;

	protected function setUp(): void {
		$this->v = new NotificationAnnotationValidator();
	}

	public function testNoAnnotationIsValid(): void {
		$this->assertSame([], $this->v->validate(['properties' => []]));
	}

	public function testEmptyMapIsRejected(): void {
		$errors = $this->v->validate(['x-openregister-notifications' => [], 'properties' => []]);
		$this->assertSame('notifications-empty', $errors[0]['code']);
	}

	public function testBadTriggerIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'x' => [
					'trigger' => ['type' => 'cron'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-trigger', $codes);
	}

	/**
	 * A parties rule with an unknown messageCategory is refused; a known one passes.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-a-parties-notification-asks-integriq-before-it-mails-a-party-req-ero-003
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#scenario-a-bad-category-is-refused-at-schema-save
	 */
	public function testAnUnknownMessageCategoryIsRejected(): void {
		$rule = [
			'trigger' => ['type' => 'updated'],
			'recipients' => [['kind' => 'parties']],
			'channels' => ['email'],
			'subject' => 'Your case changed',
		];

		$codes = array_column(
			$this->v->validate(['x-openregister-notifications' => ['x' => $rule + ['messageCategory' => 'nieuwsbrief']], 'properties' => []]),
			'code'
		);
		$this->assertContains('notification-bad-message-category', $codes);

		foreach ([null, 'case-update', 'besluit'] as $category) {
			$spec = $rule;
			if ($category !== null) {
				$spec['messageCategory'] = $category;
			}

			$this->assertSame([], $this->v->validate(['x-openregister-notifications' => ['x' => $spec], 'properties' => []]));
		}
	}

	public function testBadChannelIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'x' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['unknown-channel'],
					'subject' => 'hi',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-channel', $codes);
	}

	public function testRecipientFieldMustExist(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'x' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'field', 'field' => 'unknown']],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
				],
			],
			'properties' => ['known' => ['type' => 'string']],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-recipient-field-unknown', $codes);
	}

	/**
	 * An `email` recipient names a declared property, possibly followed
	 * through references, on a rule that sends e-mail.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#scenario-an-email-entry-on-a-rule-without-the-email-channel-is-refused-at-save
	 */
	public function testAnEmailRecipientNeedsADeclaredFieldAndTheEmailChannel(): void {
		$properties = ['supplierRef' => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/supplier'], 'looseRef' => ['type' => 'string', 'format' => 'uuid'], 'blankRef' => ['type' => 'string', '$ref' => ' '], 'subject' => ['type' => 'string']];
		$rule = static fn (array $recipient, array $channels = ['email']): array => [
			'x-openregister-notifications' => [
				'x' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [$recipient],
					'channels' => $channels,
					'subject' => 'Nieuw bericht',
				],
			],
			'properties' => $properties,
		];

		$this->assertSame([], $this->v->validate($rule(['kind' => 'email', 'field' => 'supplierRef.contactEmail'])));

		$cases = [
			'notification-recipient-field-unknown' => $rule(['kind' => 'email', 'field' => 'nope.contactEmail']),
			'notification-recipient-email-field-missing' => $rule(['kind' => 'email']),
			'notification-recipient-email-reference-has-no-ref' => $rule(['kind' => 'email', 'field' => 'looseRef.contactEmail']),
			'notification-recipient-email-reference-has-no-ref (blank)' => $rule(['kind' => 'email', 'field' => 'blankRef.contactEmail']),
			'notification-recipient-email-path-too-deep' => $rule(['kind' => 'email', 'field' => 'supplierRef.a.b.c.d']),
			'notification-recipient-email-needs-email-channel' => $rule(['kind' => 'email', 'field' => 'supplierRef.contactEmail'], ['nc-notification']),
		];
		foreach ($cases as $code => $schema) {
			$this->assertContains(explode(' ', $code)[0], array_column($this->v->validate($schema), 'code'), $code);
		}

		// An address read straight off the object goes through no reference, so it needs no `$ref`.
		$this->assertSame([], $this->v->validate($rule(['kind' => 'email', 'field' => 'subject'])));
	}

	public function testValidNoErrors(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'Meeting opened',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testMessageStringAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'Title',
					'message' => 'Body text',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testMessagePerLocaleMapAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => ['nl' => 'Titel', 'en' => 'Title'],
					'message' => ['defaultLocale' => 'en', 'nl' => 'Body', 'en' => 'Body'],
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testMalformedMessageIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'Title',
					'message' => 123,
				],
			],
			'properties' => [],
		]);
		$this->assertNotEmpty($errors);
		$this->assertSame('notification-bad-message', $errors[0]['code']);
	}

	public function testEmptyMessageStringIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'Title',
					'message' => '',
				],
			],
			'properties' => [],
		]);
		$this->assertNotEmpty($errors);
		$this->assertSame('notification-bad-message', $errors[0]['code']);
	}

	public function testGroupsRecipientAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'groups', 'groups' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testRelationRecipientAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'relation', 'relation' => 'approvers']],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testWebhookChannelRequiresUrl(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['webhook'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-webhook-no-url', $codes);
	}

	public function testWebhookChannelWithUrlAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'https://hooks.example.com/x'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testWebhookChannelAcceptsAUrlFieldInsteadOfAUrl(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'decided' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['webhook'],
					'webhook' => ['urlField' => 'outcomeCallbackUrl'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testWebhookChannelRefusesABadOrPersistentUrlField(): void {
		foreach ([['urlField' => ''], ['urlField' => 'not a name'], ['urlField' => ['x']], ['urlField' => 'outcomeCallbackUrl', 'persistent' => true]] as $hook) {
			$errors = $this->v->validate([
				'x-openregister-notifications' => [
					'decided' => [
						'trigger' => ['type' => 'updated'],
						'recipients' => [['kind' => 'users', 'users' => ['admin']]],
						'channels' => ['webhook'],
						'webhook' => $hook,
						'subject' => 'x',
					],
				],
				'properties' => [],
			]);
			$this->assertContains('notification-webhook-no-url', array_column($errors, 'code'), json_encode($hook));
		}
	}

	public function testWebhookChannelRefusesANonHttpUrl(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'ftp://hooks.example.com/x'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertContains('notification-webhook-no-url', array_column($errors, 'code'));
	}

	public function testWebhookChannelRefusesABlockWithoutAStringUrl(): void {
		foreach (['https://hooks.example.com/x', ['url' => ['https://hooks.example.com/x']], ['url' => 42], []] as $hook) {
			$errors = $this->v->validate([
				'x-openregister-notifications' => [
					'opened' => [
						'trigger' => ['type' => 'created'],
						'recipients' => [['kind' => 'users', 'users' => ['admin']]],
						'channels' => ['webhook'],
						'webhook' => $hook,
						'subject' => 'x',
					],
				],
				'properties' => [],
			]);
			$this->assertContains('notification-webhook-no-url', array_column($errors, 'code'), json_encode($hook));
		}
	}

	public function testWebhookChannelChecksAFixedUrlEvenWhenAUrlFieldIsNamed(): void {
		foreach (['https://hooks.example.com/x' => false, 'ftp://hooks.example.com/x' => true] as $url => $refused) {
			$errors = $this->v->validate([
				'x-openregister-notifications' => [
					'opened' => [
						'trigger' => ['type' => 'created'],
						'recipients' => [['kind' => 'users', 'users' => ['admin']]],
						'channels' => ['webhook'],
						'webhook' => ['url' => $url, 'urlField' => 'not a name'],
						'subject' => 'x',
					],
				],
				'properties' => [],
			]);
			$this->assertSame($refused, in_array('notification-webhook-no-url', array_column($errors, 'code'), true), $url);
		}
	}

	public function testObjectAclRecipientRequiresPermission(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'object-acl']],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-recipient-acl-bad-permission', $codes);
	}

	public function testObjectAclWithReadPermissionAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'object-acl', 'permission' => 'read']],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testExpressionRecipientRequiresResolver(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'expression']],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-recipient-expression-no-resolver', $codes);
	}

	public function testExpressionRecipientWithResolverAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'expression', 'resolver' => 'OCA\\Foo\\Resolver']],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testTalkChannelRequiresToken(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['talk'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-talk-no-token', $codes);
	}

	public function testTalkChannelWithTokenAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['talk'],
					'talk' => ['token' => 'abc123'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	/**
	 * @param array<string, mixed> $extra Extra rule keys.
	 *
	 * @return array<int, string> The error codes.
	 */
	private function smsRuleCodes(array $extra): array {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => array_merge([
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['sms'],
					'subject' => 'x',
				], $extra),
			],
			'properties' => [],
		]);

		return array_column($errors, 'code');
	}

	public function testSmsChannelWithSourceAndPhoneFieldAccepted(): void {
		$this->assertSame([], $this->smsRuleCodes(['source' => 'cmcom-sms', 'phoneField' => 'mobile']));
	}

	public function testSmsChannelWithoutSourceIsRefused(): void {
		$codes = $this->smsRuleCodes(['phoneField' => 'mobile']);
		$this->assertContains('notification-sms-no-source', $codes);
		$this->assertNotContains('notification-sms-no-phone-field', $codes);
	}

	public function testSmsChannelWithoutPhoneFieldIsRefused(): void {
		$codes = $this->smsRuleCodes(['source' => 'twilio-sms']);
		$this->assertContains('notification-sms-no-phone-field', $codes);
		$this->assertNotContains('notification-sms-no-source', $codes);
	}

	public function testSmsSourceThatIsNoStringIsRefused(): void {
		$codes = $this->smsRuleCodes(['source' => ['cmcom-sms'], 'phoneField' => 'mobile']);
		$this->assertSame(['notification-sms-no-source'], $codes);
	}

	public function testSmsPhoneFieldThatIsEmptyIsRefused(): void {
		$codes = $this->smsRuleCodes(['source' => 'cmcom-sms', 'phoneField' => '']);
		$this->assertSame(['notification-sms-no-phone-field'], $codes);
	}

	public function testSourceAndPhoneFieldAreIgnoredWithoutTheSmsChannel(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'transition', 'action' => 'open'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testEmailAndActivityChannelsAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'opened' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification', 'email', 'activity'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testScheduledTriggerRequiresIntervalSec(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'nightly' => [
					'trigger' => ['type' => 'scheduled'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-interval', $codes);
	}

	public function testScheduledTriggerRejectsTooShortInterval(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'nightly' => [
					'trigger' => ['type' => 'scheduled', 'intervalSec' => 30],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-interval', $codes);
	}

	public function testScheduledTriggerWithIntervalAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'nightly' => [
					'trigger' => ['type' => 'scheduled', 'intervalSec' => 86400],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testThresholdTriggerRequiresAggregationOpAndValue(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'overLimit' => [
					'trigger' => ['type' => 'threshold'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-threshold-no-aggregation', $codes);
		$this->assertContains('notification-threshold-bad-op', $codes);
		$this->assertContains('notification-threshold-no-value', $codes);
	}

	public function testThresholdTriggerWithFullSpecAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'overLimit' => [
					'trigger' => ['type' => 'threshold', 'aggregation' => 'totalCount', 'op' => 'gt', 'value' => 100],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['email'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	// ====================================================================
	// NL/EN i18n — Open spec item:
	//   "Notification messages MUST support i18n in Dutch and English."
	// ====================================================================

	public function testPerLocaleSubjectMapAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => [
						'nl' => 'Object {{title}} bijgewerkt',
						'en' => 'Object {{title}} updated',
					],
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testPerLocaleSubjectMapWithDefaultLocaleAccepted(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => [
						'defaultLocale' => 'nl',
						'nl' => 'NL',
						'en' => 'EN',
					],
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors);
	}

	public function testPerLocaleSubjectMapWithEmptyLocaleRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => [
						'nl' => '',
						'en' => 'EN',
					],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-subject-locale', $codes);
	}

	public function testPerLocaleSubjectMapMissingDefaultLocaleRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => [
						'defaultLocale' => 'fr',
						'nl' => 'NL',
						'en' => 'EN',
					],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-default-locale', $codes);
	}

	public function testPerLocaleSubjectMapWithOnlyDefaultLocaleKeyRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => [
						'defaultLocale' => 'nl',
					],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-no-subject', $codes);
	}

	// ====================================================================
	// Organisation gate — Open spec item:
	// "Notifications MUST be scoped to organisations for multi-tenant
	//  deployments." The dispatcher honours an optional `organisation`
	//  field at the rule level (string OR array of strings); the
	//  validator accepts both shapes and surfaces a single
	//  `notification-bad-organisation` error code for malformed inputs.
	// ====================================================================
	public function testOrganisationGateAcceptsSingleStringUuid(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => 'org-uuid-123',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertNotContains('notification-bad-organisation', $codes);
	}

	public function testOrganisationGateAcceptsArrayOfStrings(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => ['org-a', 'org-b'],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertNotContains('notification-bad-organisation', $codes);
	}

	public function testOrganisationGateRejectsEmptyString(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => '',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-organisation', $codes);
	}

	public function testOrganisationGateRejectsEmptyArray(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => [],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-organisation', $codes);
	}

	public function testOrganisationGateRejectsArrayWithEmptyEntry(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => ['org-a', ''],
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-organisation', $codes);
	}

	public function testOrganisationGateRejectsNonStringNonArray(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'pinned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'hi',
					'organisation' => 12345,
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-bad-organisation', $codes);
	}

	// -----------------------------------------------------------------------
	// calculatedChange trigger validation
	// -----------------------------------------------------------------------

	public function testCalculatedChangeTriggerWithValidSpecProducesNoErrors(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'coverageDrop' => [
					'trigger' => [
						'type' => 'calculatedChange',
						'field' => 'coveragePercent',
						'condition' => ['lt' => 0.85],
						'previously' => ['gte' => 0.85],
					],
					'recipients' => [['kind' => 'users', 'users' => ['officer']]],
					'channels' => ['nc-notification'],
					'subject' => 'Coverage dropped',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors, 'A well-formed calculatedChange spec must have no errors.');
	}

	public function testCalculatedChangeTriggerWithoutFieldIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'noField' => [
					'trigger' => [
						'type' => 'calculatedChange',
						'condition' => ['lt' => 0.85],
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-calculated-change-no-field', $codes);
	}

	public function testCalculatedChangeTriggerWithBadConditionOpIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'badOp' => [
					'trigger' => [
						'type' => 'calculatedChange',
						'field' => 'score',
						'condition' => ['between' => 5],
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-calculated-change-bad-op', $codes);
	}

	public function testCalculatedChangeTriggerWithEmptyConditionArrayIsRejected(): void {
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'emptyClause' => [
					'trigger' => [
						'type' => 'calculatedChange',
						'field' => 'score',
						'condition' => [],
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'x',
				],
			],
			'properties' => [],
		]);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-calculated-change-bad-clause', $codes);
	}

	public function testCalculatedChangeTriggerWithoutConditionOrPreviouslyIsValid(): void {
		// Open-gate variant: field is declared but no condition/previously operators.
		$errors = $this->v->validate([
			'x-openregister-notifications' => [
				'anyChange' => [
					'trigger' => [
						'type' => 'calculatedChange',
						'field' => 'score',
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'score changed',
				],
			],
			'properties' => [],
		]);
		$this->assertSame([], $errors, 'calculatedChange without condition/previously is valid (open gate).');
	}

	// -------------------------------------------------------------------
	// Phase 2 — save-time grammar validation for scheduled filter operators
	// + dedupeFields. See notification-engine-scheduled-conditions.
	// -------------------------------------------------------------------

	/**
	 * Helper: build a minimal valid scheduled notification with the given trigger overrides.
	 *
	 * @param array<string, mixed> $triggerOverrides Fields to merge into trigger.
	 *
	 * @return array<string, mixed> Full schema body ready for ->validate().
	 */
	private function scheduledSchemaWith(array $triggerOverrides): array {
		$trigger = array_merge(
			['type' => 'scheduled', 'intervalSec' => 3600],
			$triggerOverrides
		);

		return [
			'x-openregister-notifications' => [
				'taskDueSoon' => [
					'trigger' => $trigger,
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'task due soon',
				],
			],
			'properties' => [],
		];
	}

	public function testScheduledFilterScalarEntryAccepted(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['filter' => ['status' => 'open']])
		);
		$this->assertSame([], $errors);
	}

	public function testScheduledFilterMixedScalarAndOperatorAccepted(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'status' => 'open',
					'dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H'],
				],
			])
		);
		$this->assertSame([], $errors);
	}

	public function testScheduledFilterUnknownOperatorRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'status' => ['operator' => 'maybe', 'value' => 'open'],
				],
			])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter-operator', $codes);
		// Carry the structured envelope.
		foreach ($errors as $err) {
			if ($err['code'] === 'notification-scheduled-bad-filter-operator') {
				$this->assertSame('taskDueSoon', $err['ruleKey']);
				$this->assertSame('trigger.filter.status.operator', $err['field']);
				$this->assertSame('maybe', $err['value']);
				return;
			}
		}
	}

	public function testScheduledFilterMissingValueRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'status' => ['operator' => 'equals'],
				],
			])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter-missing-value', $codes);
	}

	public function testScheduledFilterBadDurationRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'dueDate' => ['operator' => 'withinNext', 'value' => '24h'],
				],
			])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter-duration', $codes);
	}

	public function testScheduledFilterBadDurationForOlderThanRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'createdAt' => ['operator' => 'olderThan', 'value' => 'thirty days'],
				],
			])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter-duration', $codes);
	}

	public function testScheduledFilterValidDurationAccepted(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H'],
					'createdAt' => ['operator' => 'olderThan', 'value' => 'P30D'],
				],
			])
		);
		$this->assertSame([], $errors);
	}

	public function testScheduledFilterEqualsAndNotEqualsAccepted(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith([
				'filter' => [
					'priority' => ['operator' => 'equals', 'value' => 'high'],
					'status' => ['operator' => 'notEquals', 'value' => 'done'],
				],
			])
		);
		$this->assertSame([], $errors);
	}

	public function testScheduledFilterNotAnArrayRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['filter' => 'invalid'])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter', $codes);
	}

	public function testScheduledDedupeFieldsValidAccepted(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['dedupeFields' => ['dueDate', 'status']])
		);
		$this->assertSame([], $errors);
	}

	public function testScheduledDedupeFieldsEmptyArrayRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['dedupeFields' => []])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-dedupe-fields', $codes);
	}

	public function testScheduledDedupeFieldsNotArrayRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['dedupeFields' => 'dueDate'])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-dedupe-fields', $codes);
	}

	public function testScheduledDedupeFieldsWithNonStringEntryRejected(): void {
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['dedupeFields' => ['dueDate', 42, 'status']])
		);
		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-dedupe-fields', $codes);
	}

	// ---- notification-scheduled-filter-grammar ----

	public function testMapWithoutOperatorIsNowAnErrorRatherThanASilentAccept(): void {
		// This is the exact hole the change closes. Before, any array lacking an
		// `operator` key was accepted as a "scalar shortcut" and then compared
		// by identity against a scalar field, so it matched nothing — forever,
		// quietly. 24 filter entries across three apps shipped this way.
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['filter' => ['status' => ['unexpected' => 'shape']]])
		);

		$this->assertContains('notification-scheduled-bad-filter-shape', array_column($errors, 'code'));
	}

	public function testOpKeyIsRejectedWithAMessageNamingOperator(): void {
		// openconnector job.job-overdue.
		$errors = $this->v->validate(
			$this->scheduledSchemaWith(['filter' => ['isEnabled' => ['op' => 'equals', 'value' => true]]])
		);

		$codes = array_column($errors, 'code');
		$this->assertContains('notification-scheduled-bad-filter-operator-key', $codes);

		$messages = implode(' ', array_column($errors, 'message'));
		$this->assertStringContainsString('"operator"', $messages);
	}

	public function testBareListAndCombinatorFiltersValidate(): void {
		// decidesk's 18 rules and shillinq's 4, which the grammar now admits.
		$this->assertSame(
			[],
            $this->v->validate($this->scheduledSchemaWith(['filter' => ['lifecycle' => ['open', 'in-uitvoering']]]))
		);

		$this->assertSame(
			[],
			$this->v->validate(
				$this->scheduledSchemaWith(
					[
						'filter' => [
							'all' => [
								['field' => 'state', 'operator' => 'notIn', 'values' => ['paid']],
								['field' => 'dueDate', 'operator' => 'before', 'value' => 'now'],
							],
						],
					]
				)
			)
		);
	}

	// ---- app-defined trigger events (issue shillinq#1193) ----

	private function appEventSchema($trigger): array {
		return [
			'x-openregister-notifications' => [
				'someRule' => [
					'trigger' => $trigger,
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'channels' => ['nc-notification'],
					'subject' => 'something happened',
				],
			],
			'properties' => [],
		];
	}

	public function testNamespacedStringTriggerIsAcceptedAsAnAppEvent(): void {
		foreach (['booking.confirmed', 'generation.draft', 'booking.reminder-due'] as $event) {
			$this->assertSame([], $this->v->validate($this->appEventSchema($event)), $event . ' should validate');
		}
	}

	public function testObjectFormMayAlsoNameAnAppEvent(): void {
		$this->assertSame([], $this->v->validate($this->appEventSchema(['event' => 'booking.cancelled'])));
	}

	public function testAppEventMustBeNamespaced(): void {
		// Without the dot, an app event could collide with a trigger type added
		// later — "onCreate" is exactly the near-miss that motivated the rule.
		$codes = array_column($this->v->validate($this->appEventSchema('onCreate')), 'code');
		$this->assertContains('notification-bad-app-event', $codes);
	}

	public function testAppEventMayNotBeAReservedTriggerType(): void {
		$errors = $this->v->validate($this->appEventSchema('scheduled'));
		$this->assertContains('notification-app-event-reserved', array_column($errors, 'code'));
		$this->assertStringContainsString('{"type": "scheduled"}', implode(' ', array_column($errors, 'message')));
	}

	public function testAppEventMayUseCamelCaseSegments(): void {
		// The dot is the safety property, not the casing. `lifecycle.optIn` is
		// as collision-proof as `lifecycle.opt-in`, and rejecting it would be
		// style-policing dressed up as a rule.
		$this->assertSame([], $this->v->validate($this->appEventSchema('lifecycle.optIn')));
		$this->assertSame([], $this->v->validate($this->appEventSchema('lifecycle.warnThreshold')));
	}

	public function testAppEventMustStartLowercase(): void {
		$codes = array_column($this->v->validate($this->appEventSchema('Booking.Confirmed')), 'code');
		$this->assertContains('notification-bad-app-event', $codes);
	}

	public function testEmptyAppEventIsRejected(): void {
		$codes = array_column($this->v->validate($this->appEventSchema('')), 'code');
		$this->assertContains('notification-bad-app-event', $codes);
	}

	public function testReservedTriggerTypesStillValidateInObjectForm(): void {
		$this->assertSame([], $this->v->validate($this->appEventSchema(['type' => 'created'])));
	}

}
