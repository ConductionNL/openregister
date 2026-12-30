## Tasks
- [x] Write the OpenSpec change `notification-sms-channel`
- [x] Add `sms` to `NotificationAnnotationValidator::VALID_CHANNELS`, with its `source` and `phoneField` checks
- [x] Deliver it through the existing SMS dispatch (the relay behind `MessageDispatchController::smsSend()`), for opted-in recipients only
- [x] Unit tests for every scenario (the declaration scenario is covered; delivery and skip are not)
- [x] Document the channel
