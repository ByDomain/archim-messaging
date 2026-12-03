<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Recoverability;

use Ecotone\Dbal\Recoverability\DbalDeadLetterBuilder;
use Ecotone\Messaging\Attribute\ServiceContext;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Handler\Recoverability\ErrorHandlerConfiguration;
use Ecotone\Messaging\Handler\Recoverability\RetryTemplateBuilder;

/**
 * What happens to a message whose asynchronous handler fails, in every deployment (docs/knowledge-base/engineering/
 * outbox.md, "Guarantees"): it is retried with a growing delay (`retry()`), then stored in the DBAL dead letter
 * (`ecotone:deadletter:list`, `ecotone:deadletter:replay`). Only Ecotone's global error handling is used; a policy per
 * handler (`#[ErrorChannel]`, `#[DelayedRetry]` in `#[Asynchronous]`) needs the Enterprise licence. Channels that only
 * forward to the broker have a policy of their own (`OutboxConfig`).
 *
 * It takes effect only when the application's default error channel is `ERROR_CHANNEL` (`withDefaultErrorChannel()`;
 * `ecotone.defaultErrorChannel` in Symfony): without it, Ecotone resends a failing message for ever, with no delay.
 * The runtime package loads this namespace and sets the default error channel; tests add `extensionObjects()`.
 */
final class ErrorHandlingConfig
{
    public const string ERROR_CHANNEL = 'errorChannel';
    public const string DEAD_LETTER = DbalDeadLetterBuilder::STORE_CHANNEL;

    /** @return list<object> */
    #[ServiceContext]
    public function errorHandling(): array
    {
        return self::extensionObjects();
    }

    /** @return list<object> */
    public static function extensionObjects(?RetryTemplateBuilder $retry = null): array
    {
        return [ErrorHandlerConfiguration::createWithDeadLetterChannel(self::ERROR_CHANNEL, $retry ?? self::retry(), self::DEAD_LETTER)];
    }

    public static function withDefaultErrorChannel(ServiceConfiguration $configuration): ServiceConfiguration
    {
        return $configuration->withDefaultErrorChannel(self::ERROR_CHANNEL);
    }

    /**
     * Five retries after 1 s, 4 s, 16 s, 64 s and 256 s, then the dead letter. Not `exponentialBackoffWithMaxDelay()`:
     * in Ecotone 1.328 a delay above the maximum ends the retries instead of being capped.
     */
    public static function retry(): RetryTemplateBuilder
    {
        return RetryTemplateBuilder::exponentialBackoff(1000, 4)->maxRetryAttempts(5);
    }
}
