<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

/**
 * rtorrent answered the call with an error (XML-RPC fault or JSON-RPC error).
 */
final class FaultException extends RpcException
{
    public function __construct(
        private readonly string $faultString,
        private readonly int $faultCode,
        private readonly ?string $method = null
    ) {
        $context = $method === null ? '' : ' to "'.$method.'"';

        // Not the exception code: the console uses it as exit status (-32700 exited with 68).
        parent::__construct('rtorrent returned an error'.$context.': '.$faultString.' (code: '.$faultCode.')');
    }

    public function withMethod(string $method): self
    {
        return new self($this->faultString, $this->faultCode, $method);
    }

    public function getFaultString(): string
    {
        return $this->faultString;
    }

    public function getFaultCode(): int
    {
        return $this->faultCode;
    }

    public function getMethod(): ?string
    {
        return $this->method;
    }
}
