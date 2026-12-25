<?php

namespace App\Documents;

use Generator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Encrypted storage for customer documents. The only class that touches the disk.
 *
 * Every document has its own directory and its own random key. The key is kept
 * in the database (itself encrypted with APP_KEY), never beside the file, so
 * erasing it makes any leftover disk blocks unreadable. Anything derived from
 * a document must go in the same directory, because destroy() removes all of it.
 *
 * Contents are encrypted in chunks (XChaCha20-Poly1305 secretstream), so large
 * files never sit whole in memory, and a changed or cut-off file is detected.
 */
class DocumentVault
{
    private const CHUNK = 65536;

    private const FILE = 'document';

    public function newStorageKey(): string
    {
        return Str::random(40);
    }

    public function newEncryptionKey(): string
    {
        return base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    /** @param resource $source */
    public function store(string $storageKey, string $encryptionKey, $source): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key($encryptionKey));

        // A stream filter would be simpler, but only ciphertext may ever reach a temporary file.
        $encrypted = tmpfile() ?: throw new RuntimeException('Could not open a temporary file.');

        try {
            $this->write($encrypted, $header);
            $chunk = $this->read($source, self::CHUNK);

            do {
                $next = $this->read($source, self::CHUNK);
                $tag = $next === ''
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $this->write($encrypted, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, $storageKey, $tag));
                $chunk = $next;
            } while ($chunk !== '');

            rewind($encrypted);
            $this->disk()->writeStream($this->directory($storageKey).'/'.self::FILE, $encrypted);
        } finally {
            if (is_resource($encrypted)) {
                fclose($encrypted);
            }
        }
    }

    /** @return Generator<int, string> the decrypted contents, piece by piece */
    public function stream(string $storageKey, string $encryptionKey): Generator
    {
        $file = $this->disk()->readStream($this->directory($storageKey).'/'.self::FILE)
            ?? throw new RuntimeException('The document is missing.');

        try {
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(
                $this->read($file, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES),
                $this->key($encryptionKey),
            );
            $tag = null;

            while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                $chunk = $this->read($file, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                $opened = $chunk === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk, $storageKey);

                if ($opened === false) {
                    throw new RuntimeException('The document failed its integrity check.');
                }

                [$plain, $tag] = $opened;
                yield $plain;
            }
        } finally {
            fclose($file);
        }
    }

    /** Deletes the document and everything derived from it. Safe to repeat. Returns how many files were removed. */
    public function destroy(string $storageKey): int
    {
        $directory = $this->directory($storageKey);
        $count = count($this->disk()->allFiles($directory));
        $this->disk()->deleteDirectory($directory);

        return $count;
    }

    /** Asks the disk again, without trusting that destroy() worked. */
    public function exists(string $storageKey): bool
    {
        clearstatcache();

        return $this->disk()->directoryExists($this->directory($storageKey));
    }

    /** @return list<string> every document on the disk. Anything else in the folder is ignored. */
    public function storageKeys(): array
    {
        return array_values(preg_grep('/^[A-Za-z0-9]{40}$/', $this->disk()->directories()) ?: []);
    }

    private function directory(string $storageKey): string
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $storageKey) !== 1) {
            throw new InvalidArgumentException('Invalid storage key.');
        }

        return $storageKey;
    }

    private function key(string $encoded): string
    {
        return (string) base64_decode($encoded, true);
    }

    /**
     * fread() may return less than asked, which would break chunk boundaries.
     *
     * @param  resource  $stream
     */
    private function read($stream, int $length): string
    {
        $data = stream_get_contents($stream, $length);

        return $data === false ? throw new RuntimeException('Could not read the document.') : $data;
    }

    /** @param resource $stream */
    private function write($stream, string $data): void
    {
        if (fwrite($stream, $data) !== strlen($data)) {
            throw new RuntimeException('Could not write the document. The disk may be full.');
        }
    }

    private function disk(): Filesystem&FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk('documents');
    }
}
