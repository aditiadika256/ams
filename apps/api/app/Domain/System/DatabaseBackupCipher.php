<?php

namespace App\Domain\System;

use RuntimeException;
use SodiumException;

class DatabaseBackupCipher
{
    private const MAGIC = 'AMSDBK01';

    private const CHUNK_BYTES = 1_048_576;

    public function encryptFile(string $sourcePath, string $targetPath, string $key): void
    {
        $this->assertKey($key);
        $source = fopen($sourcePath, 'rb');
        $target = fopen($targetPath, 'wb');

        if ($source === false || $target === false) {
            throw new RuntimeException('Unable to open temporary database archive.');
        }

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            $this->writeAll($target, self::MAGIC.$header);

            do {
                $plainText = fread($source, self::CHUNK_BYTES);
                if ($plainText === false) {
                    throw new RuntimeException('Unable to read temporary database archive.');
                }

                $isFinal = feof($source);
                if ($plainText === '' && ! $isFinal) {
                    continue;
                }

                $tag = $isFinal
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $cipherText = sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state,
                    $plainText,
                    '',
                    $tag,
                );
                $this->writeAll($target, pack('N', strlen($cipherText)).$cipherText);
            } while (! $isFinal);
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    public function decryptFile(string $sourcePath, string $targetPath, string $key): void
    {
        $this->assertKey($key);
        $source = fopen($sourcePath, 'rb');
        $target = fopen($targetPath, 'wb');

        if ($source === false || $target === false) {
            throw new RuntimeException('Unable to open encrypted database archive.');
        }

        try {
            if ($this->readExact($source, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Invalid database backup format.');
            }

            $header = $this->readExact(
                $source,
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES,
            );
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $finalChunkRead = false;

            while (! feof($source)) {
                $lengthBytes = $this->readExact($source, 4);
                if ($lengthBytes === '') {
                    break;
                }

                $length = unpack('Nlength', $lengthBytes)['length'];
                if (
                    $length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                    || $length > self::CHUNK_BYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                ) {
                    throw new RuntimeException('Invalid database backup chunk size.');
                }

                $cipherText = $this->readExact($source, $length);
                try {
                    $pulled = sodium_crypto_secretstream_xchacha20poly1305_pull(
                        $state,
                        $cipherText,
                    );
                } catch (SodiumException $exception) {
                    throw new RuntimeException('Database backup authentication failed.', previous: $exception);
                }

                if ($pulled === false) {
                    throw new RuntimeException('Database backup authentication failed.');
                }
                [$plainText, $tag] = $pulled;

                $this->writeAll($target, $plainText);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    $finalChunkRead = true;
                    if (fread($source, 1) !== '') {
                        throw new RuntimeException('Unexpected data after database backup final chunk.');
                    }
                    break;
                }
            }

            if (! $finalChunkRead) {
                throw new RuntimeException('Database backup is incomplete.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    private function assertKey(string $key): void
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Database backup encryption key is invalid.');
        }
    }

    private function readExact($stream, int $length): string
    {
        $result = '';
        while (strlen($result) < $length && ! feof($stream)) {
            $chunk = fread($stream, $length - strlen($result));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $result .= $chunk;
        }

        if (strlen($result) !== $length) {
            throw new RuntimeException('Database backup file is truncated.');
        }

        return $result;
    }

    private function writeAll($stream, string $contents): void
    {
        $offset = 0;
        while ($offset < strlen($contents)) {
            $written = fwrite($stream, substr($contents, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Unable to write database backup file.');
            }
            $offset += $written;
        }
    }
}
