## Design

The link is not built in the flow layer. `NcNotificationSender::linkParams()`
already copies `registerId`, `schemaId` and `objectUuid` from the reference
object, and `AnnotationNotifier::buildObjectLink()` already resolves them
through the deep link registry. The flow sender only failed to fill the
reference, so the fix is the reference: read `@self.register`, `@self.schema`
(string or integer) and fall back to `@self.id` / `@self.name`, the same keys
`FlowEmailAnnouncer` already reads for the e-mail event.
