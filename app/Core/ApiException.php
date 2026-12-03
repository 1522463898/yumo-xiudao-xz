<?php

declare(strict_types=1);

namespace Daoyou\Core;

/** 业务异常：携带 HTTP 状态码，由全局异常处理器输出 JSON。 */
final class ApiException extends \RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly array $extra = []
    ) {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function extra(): array
    {
        return $this->extra;
    }
}
