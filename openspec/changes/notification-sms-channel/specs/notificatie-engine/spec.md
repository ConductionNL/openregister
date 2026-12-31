## ADDED Requirements

### Requirement: A rule may deliver as SMS through a configured SMS source
A rule whose `channels` include `sms` SHALL name a `source` (one of `cmcom-sms`, `messagebird-sms`, `twilio-sms`) and a `phoneField`, the object property that holds the number. A schema save whose `sms` rule names no `source` or no `phoneField` MUST be refused with a message naming the missing key. The message goes through the same relay as `POST /api/integrations/sms/send`, and only to recipients who opted in to SMS.

#### Scenario: A notification goes out as SMS
- **GIVEN** a schema whose notification rule has `channels: ["sms"]`, a `source` naming an SMS source and a `phoneField`
- **WHEN** an object event matches the rule and the recipient opted in to SMS
- **THEN** one message is sent through that source to the number on the object
- @e2e exclude {an outbound SMS with no screen of its own; delivery is the next slice of this story}

#### Scenario: A rule without a source or phone field is refused
- **GIVEN** a schema save whose `sms` rule names no `source` or no `phoneField`
- **WHEN** the schema is saved
- **THEN** it is refused with a message naming the missing key
- @e2e exclude {a schema validation with no screen of its own; asserted by phpunit:Notifications\Service\Notification\NotificationAnnotationValidatorTest::testSmsChannelWithoutSourceIsRefused and testSmsChannelWithoutPhoneFieldIsRefused}

#### Scenario: An object without a number is skipped, not failed
- **GIVEN** a matching object whose phone property is empty
- **WHEN** the rule fires
- **THEN** no SMS is sent, the skip is logged, and the other channels of the rule still deliver
- @e2e exclude {an outbound SMS with no screen of its own; delivery is the next slice of this story}
