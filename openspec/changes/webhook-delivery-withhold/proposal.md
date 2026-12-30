# Proposal: webhook-delivery-withhold

## Summary

Another app can stop one webhook delivery before OpenRegister sends it. Right
before a delivery goes out, on the first attempt and on every retry,
OpenRegister dispatches `WebhookDeliveryRequestedEvent`. A listener that calls
`withhold()` with a reason stops that one delivery. The skip is logged with the
reason, and other webhooks of the same event are not affected.

## Why

Story ConductionNL/openregister#19418, needed by ConductionNL/pipelinq#6283.
Pipelinq must keep a contact whose BRP opt-out shields them from third parties
away from every outside system, the webhook and n8n outbox included. A webhook
flagged as the municipality's own system is exempt. Until now OpenRegister had
no point where another app could stop one delivery:
`WebhookService::deliverySkipReason()` only checks that the webhook is enabled
and that its filters match.

## What changes

- New typed event `OCA\OpenRegister\Event\WebhookDeliveryRequestedEvent`. It
  carries read-only accessors for the webhook's id, URL and configuration, the
  event name and the payload, plus `withhold(reason)`. The first reason given
  is kept.
- New `Service\Webhook\WebhookDeliveryWithhold`, carried by
  `WebhookDispatchServices` as an optional `withhold`. `WebhookService` asks it
  in `sendableDelivery()`, after the enabled and filter checks and before a
  delivery log is opened or a request is sent.

## Out of scope

- The pipelinq listener (ConductionNL/pipelinq#6283).
- The CRM synchronisation in the integration app, which needs its own hook.
