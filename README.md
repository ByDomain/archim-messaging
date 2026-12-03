# archim/messaging

How [ArchIM](https://github.com/ByDomain/ArchIM) modules talk to each other across deployments, on top of Ecotone's
Distributed Bus over AMQP. Every module uses it; it knows none of them.

## What it provides

- Public events: the `PublicEvent` contract, their payload rules and the `public.*` message headers.
- A transactional outbox (`Outbox\OutboxConfig`, `Outbox\PublicEventOutbox`): a public event is written in the
  transaction of the change that caused it and forwarded to the broker afterwards, retried until the broker is back;
  `OutboxConfig::durable()` and `OutboxConfig::forwarding()` do the same for a module's own channels.
- Error handling (`Recoverability\ErrorHandlingConfig`): retries, then a dead letter in the module's database.
- Replies across deployments (`Reply\ReplyTo`, `Reply\ReplySender`): a command carries the address its outcome is sent
  to.
- Re-publication (`Republication`): an owner's history of public events sent again to one consumer deployed later.

## Documentation

- [Public events][public-events] and [outbox][outbox].
- [Using a module][using-a-module]: how a deployment wires it.
- Decisions: [public events over AMQP with an outbox][adr-0003], [ordering across deployments][adr-0006], [initial state
  of a new consumer][adr-0010].

## License

Apache License 2.0: see the `LICENSE` file.

[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
[outbox]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/outbox.md
[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[adr-0003]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0003-integration-through-public-events-over-amqp-with-outbox.md
[adr-0006]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0006-ordering-across-deployments.md
[adr-0010]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0010-initial-state-of-a-new-consumer-of-public-events.md
