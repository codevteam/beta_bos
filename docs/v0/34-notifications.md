# ADR-034: Notifications Model

## Status
Accepted

## Date
2026-08-17

## Context

Beta BOS needs tenant-aware notifications for:

- store registration
- store recovery
- staff invitation and approval
- login and security events
- order and payment events

The MVP channels are email and in-app delivery.

## Decision

Implement notifications as a tenant-aware domain with:

- notification event records
- channel delivery records
- templates
- user/channel preferences
- delivery status and retry tracking

MVP channels:

- email
- in-app

## Consequences

- Notification delivery becomes auditable.
- Onboarding and commerce flows can emit user-visible events.
- Preferences and delivery history can be managed centrally.

## Alternatives Considered

### Ad hoc mail sending only

- Pros: fastest to start
- Cons: no audit trail, no retry model, no central management
- Rejected in favor of a dedicated notification domain

## Related Documents

- [Architecture Contract](./26-architecture-contract.md)
- [App Auth and Bootstrap Plan](./32-app-auth-bootstrap-plan.md)
- [Decisions](./18-decisions.md)
