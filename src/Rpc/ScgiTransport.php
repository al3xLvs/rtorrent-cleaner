<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

/**
 * SCGI transport to rtorrent (network.scgi.open_port or network.scgi.open_local).
 *
 * One connection per request: rtorrent closes it once the response is written.
 */
final class ScgiTransport
{
    /**
     * @param string $address        stream address: "tcp://host:port" or "unix:///path/to/rpc.socket"
     * @param float  $connectTimeout seconds
     * @param float  $timeout        seconds without activity before a read or a write is abandoned
     */
    public function __construct(
        private readonly string $address,
        private readonly float $connectTimeout = 10.0,
        private readonly float $timeout = 60.0
    ) {
    }

    /**
     * @param int|string $port the SCGI port, or -1 when $host is the path of a socket file
     */
    public static function fromHostAndPort(string $host, int|string $port): self
    {
        return new self((int) $port === -1 ? 'unix://'.$host : 'tcp://'.$host.':'.$port);
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    /**
     * Sends a request body and returns the response body.
     *
     * @throws ConnectionException when rtorrent cannot be reached or does not answer in time
     * @throws RpcException        when the response is empty, incomplete or not of the expected type
     */
    public function request(string $body, string $contentType): string
    {
        $stream = @stream_socket_client($this->address, $errorCode, $errorMessage, $this->connectTimeout);

        if ($stream === false) {
            throw new ConnectionException('Unable to connect to rtorrent ('.$this->address.'). '.$errorMessage.' (code: '.$errorCode.')');
        }

        try {
            $seconds = (int) $this->timeout;
            stream_set_timeout($stream, $seconds, (int) (($this->timeout - $seconds) * 1000000));
            $this->write($stream, self::frame($body, $contentType));
            $response = $this->read($stream);
        } finally {
            fclose($stream);
        }

        return $this->parseResponse($response, $contentType);
    }

    /**
     * SCGI request: netstring of the null-separated headers, followed by the body.
     * rtorrent requires CONTENT_LENGTH to be the first header.
     */
    private static function frame(string $body, string $contentType): string
    {
        $headers = "CONTENT_LENGTH\0".strlen($body)."\0"
            ."SCGI\0"."1\0"
            ."CONTENT_TYPE\0".$contentType."\0";

        return strlen($headers).':'.$headers.','.$body;
    }

    /**
     * @param resource $stream
     */
    private function write($stream, string $data): void
    {
        $length = strlen($data);

        for ($written = 0; $written < $length; $written += $bytes) {
            $bytes = @fwrite($stream, substr($data, $written));

            if ($bytes === false || $bytes === 0) {
                $this->assertNotTimedOut($stream);

                throw new ConnectionException('Unable to send the request to rtorrent ('.$this->address.').');
            }
        }
    }

    /**
     * @param resource $stream
     */
    private function read($stream): string
    {
        $response = @stream_get_contents($stream);
        $this->assertNotTimedOut($stream);

        if ($response === false) {
            throw new ConnectionException('Unable to read the response of rtorrent ('.$this->address.').');
        }

        return $response;
    }

    /**
     * @param resource $stream
     */
    private function assertNotTimedOut($stream): void
    {
        if (stream_get_meta_data($stream)['timed_out']) {
            throw new ConnectionException('rtorrent ('.$this->address.') did not answer within '.$this->timeout.' seconds.');
        }
    }

    private function parseResponse(string $response, string $contentType): string
    {
        if ($response === '') {
            throw new RpcException('rtorrent ('.$this->address.') closed the connection without answering: the request was rejected.');
        }

        // rtorrent separates the headers with CRLF; accept bare LF too.
        $crlf = strpos($response, "\r\n\r\n");
        $lf = strpos($response, "\n\n");

        if ($crlf === false && $lf === false) {
            throw new RpcException('Malformed response from rtorrent ('.$this->address.'): no SCGI header found.');
        }

        [$end, $separatorLength] = $lf === false || ($crlf !== false && $crlf < $lf) ? [$crlf, 4] : [$lf, 2];
        $body = (string) substr($response, $end + $separatorLength);
        $headers = [];

        foreach (preg_split('/\r?\n/', substr($response, 0, $end)) as $line) {
            $parts = explode(':', $line, 2);

            if (count($parts) !== 2) {
                throw new RpcException('Malformed response from rtorrent ('.$this->address.'): invalid SCGI header "'.$line.'".');
            }

            $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
        }

        if (isset($headers['status']) && preg_match('/^200\b/', $headers['status']) !== 1) {
            throw new RpcException('rtorrent ('.$this->address.') answered with the status "'.$headers['status'].'".');
        }

        if (isset($headers['content-length']) && $headers['content-length'] !== (string) strlen($body)) {
            throw new RpcException('Incomplete response from rtorrent ('.$this->address.'): '.strlen($body).' bytes received, '.$headers['content-length'].' expected.');
        }

        if (isset($headers['content-type'])) {
            $mediaType = strtolower(trim(explode(';', $headers['content-type'])[0]));

            if ($mediaType !== $contentType) {
                throw new RpcException('rtorrent ('.$this->address.') answered with "'.$mediaType.'" instead of "'.$contentType.'".');
            }
        }

        return $body;
    }
}
