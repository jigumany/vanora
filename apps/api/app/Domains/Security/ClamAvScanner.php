<?php

namespace App\Domains\Security;

final class ClamAvScanner implements MalwareScanner
{
    public function clean(string $bytes): bool
    {
        $host = (string) config('malware.host');
        $port = (int) config('malware.port');
        $timeout = (float) config('malware.timeout_seconds');
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errorCode, $errorMessage, $timeout, STREAM_CLIENT_CONNECT);
        if (! is_resource($socket)) {
            throw new \RuntimeException('The malware scanning service is unavailable.');
        }

        try {
            stream_set_timeout($socket, (int) ceil($timeout));
            $this->writeAll($socket, "zINSTREAM\0");
            foreach (str_split($bytes, 64 * 1024) as $chunk) {
                $this->writeAll($socket, pack('N', strlen($chunk)).$chunk);
            }
            $this->writeAll($socket, pack('N', 0));
            $response = fread($socket, 1024);
            $meta = stream_get_meta_data($socket);
            if (! is_string($response) || $response === '' || $meta['timed_out']) {
                throw new \RuntimeException('The malware scanner returned no trusted result.');
            }
            if (str_contains($response, ' FOUND')) {
                return false;
            }
            if (str_contains($response, ' OK')) {
                return true;
            }

            throw new \RuntimeException('The malware scanner returned an unrecognised result.');
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function writeAll($socket, string $bytes): void
    {
        $offset = 0;
        $length = strlen($bytes);
        while ($offset < $length) {
            $written = fwrite($socket, substr($bytes, $offset));
            if ($written === false || $written === 0) {
                throw new \RuntimeException('The malware scanner connection was interrupted.');
            }
            $offset += $written;
        }
    }
}
